<?php

namespace App\Http\Controllers;

use App\Exceptions\BusinessException;
use App\Models\Attachment;
use App\Models\Customer;
use App\Models\DevGroup;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\SafeUrl;
use App\Services\AttachmentStore;
use App\Services\Audit;
use App\Services\DevAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'groups' => DevGroup::options(), 'assignees' => $this->assignees(),
        ]);
    }

    public function create(Request $request)
    {
        $customer = Customer::find($request->integer('customer'));

        return view('tickets.create', ['customer' => $customer, 'customers' => Customer::where('is_active', true)->orderBy('name')->pluck('name'), 'groups' => DevGroup::options(), 'people' => $this->people($customer, null), 'devs' => app(DevAccess::class)->accountNames()]);
    }

    /** Một khách, nhiều ý. Lưu hết hoặc không lưu ý nào. */
    public function store(Request $request, AttachmentStore $files)
    {
        // Ngày gửi luôn là hôm nay và trạng thái luôn là Mới nên không nhận từ biểu mẫu.
        $rules = collect($this->rules())->mapWithKeys(fn ($rule, $field) => ["items.*.$field" => $rule])->all();
        $data = $request->validate([
            'customer' => ['required', 'string', 'max:1000'], 'customer_name' => ['nullable', 'string', 'max:191'], 'source' => $this->sourceRule(),
            'items' => ['required', 'array', 'max:'.config('ticketing.max_items')], 'items.*' => ['array'],
        ] + $rules);
        [$customer, $new, $numbers] = DB::transaction(function () use ($request, $files, $data) {
            $customer = Customer::locate($data['customer']);
            $new = $customer === null;
            $customer ??= $this->newCustomer($data['customer'], $data['customer_name'] ?? null);
            // Khóa phiếu của khách để hai người nhập cùng lúc không trùng số ý.
            Customer::whereKey($customer->id)->lockForUpdate()->first();
            $number = (int) $customer->tickets()->max('number');
            $numbers = [];
            foreach ($data['items'] as $item) {
                $ticket = new Ticket(array_diff_key($item, ['files' => 1]) + ['source' => $data['source'], 'received_on' => vn(now(), 'Y-m-d'), 'customer_id' => $customer->id, 'number' => ++$number, 'created_by' => $request->user()->id]);
                $ticket->save();
                $this->attach($request, $ticket, $files, $item['files'] ?? []);
                $ticket->log('Thêm yêu cầu');
                $numbers[] = $number;
            }

            return [$customer, $new, $numbers];
        });
        $message = 'Đã lưu ý '.implode(', ', $numbers)." của {$customer->name}.".($new ? ' Khách này vừa được thêm mới, hãy bổ sung PM, Account, Dev ở trang khách.' : '');

        return $this->done($request, ['message' => $message], route('customers.show', $customer));
    }

    public function show(Ticket $ticket)
    {
        return view('tickets.show', ['ticket' => $ticket->load(['customer', 'files', 'logs.user']), 'groups' => DevGroup::options($ticket->dev_group_id), 'people' => $this->people($ticket->customer, $ticket->assignee)]);
    }

    public function update(Request $request, Ticket $ticket, AttachmentStore $files)
    {
        $data = $request->validate([
            'version' => ['required', 'integer'], 'received_on' => ['required', 'date_format:Y-m-d'], 'source' => $this->sourceRule(), 'status' => ['required', Rule::in(array_keys(config('ticketing.statuses')))],
            'dev_note' => ['nullable', 'string', 'max:10000'], 'report_note' => ['nullable', 'string', 'max:150'],
        ] + $this->rules());
        DB::transaction(function () use ($request, $ticket, $files, $data) {
            $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->first();
            if ((int) $ticket->updated_at->timestamp !== $request->integer('version')) {
                throw BusinessException::conflict('Yêu cầu vừa được người khác sửa.');
            }
            $before = clone $ticket;
            $ticket->fill(array_diff_key($data, ['status' => 1, 'version' => 1, 'files' => 1]));
            $ticket->moveTo($data['status']);
            $changed = $this->describe($before, $ticket);
            $ticket->save();
            $added = $this->attach($request, $ticket, $files, $data['files'] ?? []);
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

    /** @return array<string, array<int, mixed>> */
    private function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:20000'], 'deadline' => ['nullable', 'date_format:Y-m-d'], 'error_url' => ['nullable', 'string', 'max:1000', new SafeUrl],
            'dev_group_id' => ['nullable', 'integer', 'exists:dev_groups,id'], 'assignee' => ['nullable', 'string', 'max:100'], 'effort' => ['nullable', 'string', 'max:60'],
            'support_note' => ['nullable', 'string', 'max:10000'],
            'files' => ['nullable', 'array', 'max:'.config('ticketing.attachments.max_files')], 'files.*' => ['file', 'max:'.config('ticketing.attachments.max_kb')],
        ];
    }

    private function sourceRule(): array
    {
        return ['required', Rule::in(array_keys(config('ticketing.sources')))];
    }

    private function attach(Request $request, Ticket $ticket, AttachmentStore $files, array $uploads): int
    {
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

    /** Link lạ thì cần tên khách. Tên đã có mà chưa có website thì gắn website vào khách đó. */
    private function newCustomer(string $input, ?string $name): Customer
    {
        $domain = Customer::domainOf($input);
        if ($domain === null) {
            if (mb_strlen(trim($input)) > 191) {
                throw ValidationException::withMessages(['customer' => 'Tên khách tối đa 191 ký tự.']);
            }

            return Customer::create(['name' => trim($input)]);
        }
        if (blank($name)) {
            throw ValidationException::withMessages(['customer_name' => "Chưa có khách nào dùng $domain. Hãy nhập tên khách."]);
        }
        $customer = Customer::named($name) ?? new Customer(['name' => trim($name)]);
        if ($customer->website_url) {
            throw ValidationException::withMessages(['customer_name' => "Khách {$customer->name} đang có website khác là {$customer->website_url}. Hãy đặt tên khác hoặc sửa website ở trang khách."]);
        }
        $scheme = str_starts_with(strtolower(trim($input)), 'http://') ? 'http' : 'https';
        $customer->fill(['website_url' => "$scheme://$domain"])->save();

        return $customer;
    }

    /**
     * Người có thể thực hiện: dev của khách, team Support và các tài khoản dev khác. Tên đang ghi mà không còn trong danh sách vẫn được giữ.
     *
     * @return array<string, list<string>>
     */
    private function people(?Customer $customer, ?string $current): array
    {
        $access = app(DevAccess::class);
        $devs = $access->assignable($customer);
        $groups = [
            'Dev của khách' => $devs,
            'Dev khác' => $access->missing($access->accountNames(), $devs),
            'Team Support' => User::support()->orderBy('name')->pluck('name')->all(),
        ];
        if ($current && ! in_array($current, array_merge(...array_values($groups)), true)) {
            $groups['Đang ghi'] = [$current];
        }

        return array_filter($groups);
    }

    /** Tên đã dùng gần đây, để lọc danh sách. */
    private function assignees()
    {
        return Ticket::whereNotNull('assignee')->where('updated_at', '>', now()->subYear())->distinct()->orderBy('assignee')->pluck('assignee');
    }
}
