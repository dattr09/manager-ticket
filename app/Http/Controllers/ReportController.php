<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    private const FILTERS = ['customer', 'website', 'team', 'assignee', 'category', 'priority', 'scope_status'];

    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request)
    {
        [$from, $to, $filters] = $this->input($request);
        $scope = $this->reports->period($from, $to)->scope($request->user(), $filters);

        return view('reports.index', ['summary' => $this->reports->summary($scope), 'from' => $from, 'to' => $to, 'filters' => $filters] + $this->options($request->user()));
    }

    public function tickets(Request $request)
    {
        [$from, $to, $filters] = $this->input($request);
        $rows = $this->reports->rows($this->reports->period($from, $to)->scope($request->user(), $filters))->paginate(50)->withQueryString();
        if ($request->expectsJson()) {
            return response()->json($rows->through(fn ($t) => array_combine(['code', 'website', 'customer', 'subject', 'status', 'priority', 'team', 'assignee', 'support', 'received', 'closed', 'hours', 'sla', 'waiting'], $this->internalRow($t))));
        }

        return view('reports.tickets', ['rows' => $rows, 'reports' => $this->reports, 'from' => $from, 'to' => $to, 'filters' => $filters]);
    }

    /** Xem trước bản gửi khách: đúng một khách, chỉ các trường được phép ra ngoài. */
    public function client(Request $request)
    {
        [$from, $to, $filters] = $this->input($request);
        $customers = $this->options($request->user())['customers'];
        $rows = ! empty($filters['customer']) && $customers->contains('id', (int) $filters['customer']) ? $this->clientRows($request->user(), $from, $to, $filters) : collect();

        return view('reports.client', compact('rows', 'from', 'to', 'filters', 'customers'));
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to, $filters] = $this->input($request);
        $user = $request->user();
        $format = $request->validate(['format' => ['required', Rule::in(['internal', 'client'])], 'previewed' => ['required_if:format,client', 'accepted_if:format,client']])['format'];
        abort_unless($user->allows($format === 'client' ? 'reports.client' : 'reports.export'), 403);

        if ($format === 'client') {
            abort_unless(! empty($filters['customer']) && $user->canSeeCustomer((int) $filters['customer']), 404);
            $header = ['Website', 'Mã yêu cầu', 'STT', 'Hạng mục', 'Trạng thái', 'Kết quả', 'Đường dẫn kiểm tra', 'Việc tiếp theo'];
            $rows = $this->clientRows($user, $from, $to, $filters);
        } else {
            $header = ['Mã', 'Website', 'Khách hàng', 'Tiêu đề', 'Trạng thái', 'Ưu tiên', 'Nhóm', 'Người xử lý', 'Đầu mối Support', 'Giờ nhận', 'Giờ đóng', 'Giờ công (giờ)', 'SLA vòng hiện tại', 'Lý do chờ'];
            $rows = $this->reports->rows($this->reports->period($from, $to)->scope($user, $filters))->lazy(200)->map(fn ($t) => $this->internalRow($t));
        }
        Audit::log('report_exported', null, ['format' => $format, 'from' => $from, 'to' => $to, 'filters' => $filters]);

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(ReportService::csvCell(...), array_values($row)), escape: '');
            }
            fclose($out);
        }, ($format === 'client' ? 'bao-cao-khach' : 'bao-cao-noi-bo')."-$from-$to.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function internalRow(Ticket $t): array
    {
        return [
            $t->code, $t->website->domain, $t->customer->name, $t->subject, $t->status->label(), $t->priority, $t->team?->name, $t->assignee?->name, $t->supportOwner->name,
            vn($t->received_at), vn($t->closed_at, empty: ''), number_format(($t->work_seconds ?? 0) / 3600, 2, '.', ''), $this->reports->slaText($t),
            $t->openWaiting ? label('waiting_reasons', $t->openWaiting->reason).': '.$t->openWaiting->waiting_for : '',
        ];
    }

    private function clientRows(User $user, string $from, string $to, array $filters)
    {
        abort_unless($user->canSeeCustomer((int) $filters['customer']), 404);
        $next = ['WAITING' => 'Chờ thông tin để tiếp tục', 'RESOLVED' => 'Nhờ quý khách kiểm tra và xác nhận', 'CLOSED' => 'Đã hoàn tất'];

        return $this->reports->rows($this->reports->period($from, $to)->scope($user, $filters))->where('tickets.status', '<>', 'CANCELLED')->with('items')->get()
            ->flatMap(fn (Ticket $t) => $t->items->map(fn ($i) => [
                $t->website->domain, $t->code, $i->source_no ?: $i->position, $i->title, config("ticketing.item_statuses_client.{$i->status}"), $i->client_result ?? '', $i->client_url ?? '',
                $next[$t->status->value] ?? 'Team tiếp tục xử lý và cập nhật',
            ]));
    }

    /** @return array{0: string, 1: string, 2: array} */
    private function input(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']] + array_fill_keys(self::FILTERS, ['nullable', 'string', 'max:40']));

        return [$data['from'] ?? vn(now(), 'Y-m-01'), $data['to'] ?? vn(now(), 'Y-m-d'), array_filter(array_intersect_key($data, array_flip(self::FILTERS)))];
    }

    private function options(User $user): array
    {
        $ids = $user->customerIds();
        $tickets = Ticket::reportableTo($user);

        return [
            'customers' => Customer::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'name']),
            'teams' => Team::orderBy('name')->get(['id', 'name']), 'categories' => Category::orderBy('code')->get(['id', 'code', 'name']),
            'people' => User::whereIn('id', (clone $tickets)->select('assignee_id'))->orderBy('name')->get(['id', 'name']),
        ];
    }
}
