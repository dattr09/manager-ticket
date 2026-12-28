<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Customer;
use App\Models\Ticket;
use App\Services\AttachmentStore;
use App\Services\Audit;
use App\Services\DevAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Trang dev mở bằng link và mã 6 số. Dev xem phiếu và báo Done, không sửa được phần khác. */
class DevController extends Controller
{
    public function __construct(private readonly DevAccess $access) {}

    public function show(Request $request, string $token)
    {
        $customer = $this->customer($token);
        if (! $this->access->allows($request)) {
            // Chưa nhập mã thì không lộ cả tên khách.
            return $this->sealed(response()->view('dev.code', ['token' => $token]));
        }

        // Ý đã báo xong nằm dưới các ý còn phải làm.
        [$reported, $tickets] = $customer->tickets()->open()->with(['group', 'files'])->orderBy('number')->get()->partition(fn (Ticket $t) => $t->status === 'dev_done');

        return $this->sealed(response()->view('dev.show', [
            'customer' => $customer,
            'showAccounts' => filled($customer->accounts) && $tickets->isNotEmpty(),
            'devName' => $request->session()->get('dev_name'),
            'tickets' => $tickets, 'reported' => $reported,
            'finished' => $customer->tickets()->where('status', 'done')->with(['group', 'files'])->latest('done_at')->limit(20)->get(),
        ]));
    }

    public function unlock(Request $request, string $token)
    {
        $this->customer($token);
        $code = preg_replace('/\s+/', '', (string) $request->input('access_code'));
        $error = $this->access->unlock($request, $code);

        return $error ? back()->withErrors(['access_code' => $error]) : redirect()->route('dev.show', $token);
    }

    /** Tài khoản chỉ được gửi khi dev bấm xem và khách còn việc phải làm. Mỗi lần xem được ghi nhật ký. */
    public function accounts(Request $request, string $token)
    {
        $customer = $this->customer($token);
        abort_unless($this->access->allows($request) && $customer->tickets()->whereIn('status', config('ticketing.report_statuses'))->exists(), 403);
        Audit::log('accounts_viewed_by_link', $customer);

        return $this->sealed(response()->json(['accounts' => $customer->accounts]));
    }

    /** Dev báo xong. Mã mở link là mã chung nên dev tự ghi tên. */
    public function markDone(Request $request, string $token, int $number)
    {
        $data = $request->validate(['dev_name' => ['required', 'string', 'max:100'], 'done_note' => ['nullable', 'string', 'max:1000']]);

        return $this->change($request, $token, $number, function (Ticket $ticket) use ($request, $data) {
            if (! $ticket->isWithDev()) {
                return null;
            }
            $ticket->moveTo('dev_done');
            $ticket->dev_done_by = $data['dev_name'];
            if (filled($data['done_note'] ?? null)) {
                $ticket->dev_note = trim($ticket->dev_note."\n".vn(now(), 'd/m').' '.$data['done_note']);
            }
            $request->session()->put('dev_name', $data['dev_name']);

            return "{$data['dev_name']} bấm Done".(filled($data['done_note'] ?? null) ? ': '.$data['done_note'] : '');
        }, 'Đã báo Support: ý :number xong.');
    }

    /** Bấm nhầm Done: mở lại khi Support chưa phản hồi khách. */
    public function undo(Request $request, string $token, int $number)
    {
        return $this->change($request, $token, $number, function (Ticket $ticket) {
            if ($ticket->status !== 'dev_done') {
                return null;
            }
            $ticket->moveTo('doing');

            return 'Dev mở lại, chưa xong';
        }, 'Đã mở lại ý :number.');
    }

    private function change(Request $request, string $token, int $number, callable $apply, string $message)
    {
        $customer = $this->customer($token);
        if (! $this->access->allows($request)) {
            return redirect()->route('dev.show', $token);
        }
        $log = DB::transaction(function () use ($customer, $number, $apply) {
            $ticket = $customer->tickets()->where('number', $number)->lockForUpdate()->firstOrFail();
            if ($log = $apply($ticket)) {
                $ticket->save();
                $ticket->log($log);
            }

            return $log;
        });

        return redirect()->route('dev.show', $token)->with($log ? 'success' : 'warning', $log ? str_replace(':number', (string) $number, $message) : "Ý $number vừa được Support cập nhật, hãy xem trạng thái mới bên dưới.");
    }

    public function file(Request $request, string $token, Attachment $attachment, AttachmentStore $files)
    {
        $customer = $this->customer($token);
        abort_unless($this->access->allows($request) && $attachment->ticket->customer_id === $customer->id && $attachment->ticket->status !== 'cancelled', 404);

        return $files->respond($attachment);
    }

    private function customer(string $token): Customer
    {
        return Customer::where('is_active', true)->where('share_token', $token)->firstOrFail();
    }

    private function sealed($response)
    {
        return $response->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
