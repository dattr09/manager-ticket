<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessException;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\DevGroup;
use App\Models\Renewal;
use App\Models\Ticket;
use App\Rules\SafeUrl;
use App\Services\AttachmentStore;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TicketController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->validate([
            'status' => ['nullable', Rule::in(['open', 'late', 'all', ...array_keys(config('ticketing.statuses'))])],
            'group' => ['nullable', 'integer'], 'assignee' => ['nullable', 'string', 'max:100'], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filter['status'] ?? (isset($filter['q']) ? 'all' : 'open');
        $today = vn(now(), 'Y-m-d');
        $base = Ticket::query()
            ->when($filter['group'] ?? null, fn ($q, $id) => $q->where('dev_group_id', $id))
            ->when($filter['assignee'] ?? null, fn ($q, $name) => $q->where('assignee', $name))
            ->when($filter['q'] ?? null, function ($q, $text) {
                $like = '%'.addcslashes($text, '%_\\').'%';
                $q->where(fn ($w) => $w->where('content', 'like', $like)->orWhere('report_note', 'like', $like)->orWhere('assignee', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('website_url', 'like', $like)));
            });
        $counts = (clone $base)->toBase()->selectRaw('status, COUNT(*) total')->groupBy('status')->pluck('total', 'status');
        $late = (clone $base)->open()->where('deadline', '<', $today)->count();
        $tickets = (clone $base)->with(['customer', 'group'])->withCount('files')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'late', fn ($q) => $q->open()->where('deadline', '<', $today))
            ->when(! in_array($status, ['open', 'late', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when(in_array($status, ['all', 'done', 'cancelled'], true), fn ($q) => $q->latest('updated_at'), fn ($q) => $q->orderByRaw('deadline IS NULL')->orderBy('deadline'))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('tickets.index', [
            'tickets' => $tickets, 'status' => $status, 'counts' => $counts, 'late' => $late, 'filter' => $filter,
            'groups' => DevGroup::options(), 'assignees' => $this->assignees(), 'due' => Renewal::due()->with('customer')->orderBy('expires_on')->get(),
        ]);
    }

    public function create(Request $request)
    {
        // Thêm ý tiếp theo: giữ khách, nguồn, mảng và người làm của ý vừa lưu.
        $previous = Ticket::with('customer')->find($request->integer('after'));
        $customer = $previous?->customer ?? Customer::find($request->integer('customer'));
        $ticket = new Ticket(['source' => $previous?->source ?? 'zalo', 'received_on' => vn(now(), 'Y-m-d'), 'dev_group_id' => $previous?->dev_group_id, 'assignee' => $previous?->assignee, 'deadline' => $previous?->deadline]);

        return view('tickets.create', ['ticket' => $ticket, 'customer' => $customer, 'customers' => Customer::where('is_active', true)->orderBy('name')->pluck('name'), 'groups' => DevGroup::options(), 'assignees' => $this->assignees()]);
    }

    public function store(Request $request, AttachmentStore $files)
    {
        $name = $request->validate(['customer_name' => ['required', 'string', 'max:191']])['customer_name'];
        $data = $this->validated($request);
        [$ticket, $new] = DB::transaction(function () use ($request, $files, $name, $data) {
            $customer = Customer::named($name);
            $new = $customer === null;
            $customer ??= Customer::create(['name' => trim($name)]);
            // Khóa phiếu của khách để hai người nhập cùng lúc không trùng số ý.
            Customer::whereKey($customer->id)->lockForUpdate()->first();
            $ticket = new Ticket(array_diff_key($data, ['status' => 1]) + ['customer_id' => $customer->id, 'number' => (int) $customer->tickets()->max('number') + 1, 'created_by' => $request->user()->id]);
            $ticket->moveTo($data['status'] ?? 'new');
            $ticket->save();
            $this->attach($request, $ticket, $files);
            $ticket->log('Thêm yêu cầu');

            return [$ticket, $new];
        });
        $message = "Đã lưu ý {$ticket->number} của {$ticket->customer->name}.".($new ? ' Khách này vừa được tạo mới.' : '');

        return $this->done($request, ['message' => $message], $request->boolean('next') ? route('tickets.create', ['after' => $ticket->id]) : route('customers.show', $ticket->customer_id));
    }

    public function show(Ticket $ticket)
    {
        return view('tickets.show', ['ticket' => $ticket->load(['customer', 'files', 'logs.user']), 'groups' => DevGroup::options($ticket->dev_group_id), 'assignees' => $this->assignees()]);
    }

    public function update(Request $request, Ticket $ticket, AttachmentStore $files)
    {
        $request->validate(['version' => ['required', 'integer']]);
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $ticket, $files, $data) {
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->first();
            if ((int) $ticket->updated_at->timestamp !== $request->integer('version')) {
                throw BusinessException::conflict('Yêu cầu vừa được người khác sửa.');
            }
            $before = clone $ticket;
            $ticket->fill(array_diff_key($data, ['status' => 1]));
            $ticket->moveTo($data['status']);
            $changed = $this->describe($before, $ticket);
            $ticket->save();
            $added = $this->attach($request, $ticket, $files);
            foreach ([$changed, $added ? "Thêm $added tệp" : null] as $line) {
                if ($line) {
                    $ticket->log($line);
                }
            }
        });

        return $this->done($request, ['message' => 'Đã lưu yêu cầu.'], route('tickets.show', $ticket));
    }

    /** Đổi trạng thái ngay trên danh sách. */
    public function status(Request $request, Ticket $ticket)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(config('ticketing.statuses')))]]);
        DB::transaction(function () use ($ticket, $data) {
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->first();
            $old = $ticket->status;
            if ($old !== $data['status']) {
                $ticket->moveTo($data['status']);
                $ticket->save();
                $ticket->log('Trạng thái: '.label('statuses', $old).' → '.label('statuses', $ticket->status));
            }
        });

        return $this->done($request, ['message' => "{$ticket->customer->name}, ý {$ticket->number}: ".label('statuses', $data['status']).'.']);
    }

    public function file(Attachment $attachment, AttachmentStore $files)
    {
        return $files->respond($attachment);
    }

    public function deleteFile(Request $request, Attachment $attachment, AttachmentStore $files)
    {
        $ticket = $attachment->ticket;
        $files->delete($attachment);
        $ticket->log("Xóa tệp {$attachment->original_name}");
        Audit::log('attachment_deleted', $attachment, ['ticket' => $ticket->id]);

        return $this->done($request, ['message' => 'Đã xóa tệp.'], route('tickets.show', $ticket));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:20000'], 'source' => ['required', Rule::in(array_keys(config('ticketing.sources')))],
            'received_on' => ['required', 'date_format:Y-m-d'], 'deadline' => ['nullable', 'date_format:Y-m-d'], 'error_url' => ['nullable', 'string', 'max:1000', new SafeUrl],
            'dev_group_id' => ['nullable', 'integer', 'exists:dev_groups,id'], 'assignee' => ['nullable', 'string', 'max:100'], 'effort' => ['nullable', 'string', 'max:60'],
            'dev_note' => ['nullable', 'string', 'max:10000'], 'support_note' => ['nullable', 'string', 'max:10000'], 'report_note' => ['nullable', 'string', 'max:150'],
            'status' => [$request->isMethod('POST') ? 'nullable' : 'required', Rule::in(array_keys(config('ticketing.statuses')))],
            'files' => ['nullable', 'array', 'max:'.config('ticketing.attachments.max_files')], 'files.*' => ['file', 'max:'.config('ticketing.attachments.max_kb')],
        ]);

        return array_diff_key($data, ['files' => 1]);
    }

    private function attach(Request $request, Ticket $ticket, AttachmentStore $files): int
    {
        $uploads = $request->file('files', []);
        foreach ($uploads as $upload) {
            $files->store($upload, $request->user(), ['ticket_id' => $ticket->id]);
        }

        return count($uploads);
    }

    private function describe(Ticket $before, Ticket $after): ?string
    {
        $lines = [];
        if ($before->status !== $after->status) {
            $lines[] = 'Trạng thái: '.label('statuses', $before->status).' → '.label('statuses', $after->status);
        }
        if ($before->assignee !== $after->assignee) {
            $lines[] = 'Người làm: '.($before->assignee ?: 'chưa có').' → '.($after->assignee ?: 'chưa có');
        }
        if ($before->deadline?->format('Y-m-d') !== $after->deadline?->format('Y-m-d')) {
            $lines[] = 'Deadline: '.($before->deadline?->format('d/m/Y') ?? 'chưa có').' → '.($after->deadline?->format('d/m/Y') ?? 'chưa có');
        }
        $names = ['content' => 'nội dung', 'dev_note' => 'kỹ thuật note', 'support_note' => 'support note', 'effort' => 'số giờ', 'error_url' => 'link xem lỗi', 'dev_group_id' => 'mảng', 'report_note' => 'ghi chú ngắn'];
        $edited = array_intersect_key($names, array_filter($names, fn ($f) => $before->$f != $after->$f, ARRAY_FILTER_USE_KEY));
        if ($edited) {
            $lines[] = 'Sửa '.implode(', ', $edited);
        }

        return $lines ? implode('. ', $lines) : null;
    }

    /** Tên đã dùng gần đây, để gợi ý khi gõ. */
    private function assignees()
    {
        return Ticket::whereNotNull('assignee')->where('updated_at', '>', now()->subYear())->distinct()->orderBy('assignee')->pluck('assignee');
    }
}
