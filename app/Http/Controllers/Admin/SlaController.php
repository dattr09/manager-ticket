<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessCalendar;
use App\Models\SlaPolicy;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SlaController extends Controller
{
    public function index()
    {
        return view('admin.sla', ['calendars' => BusinessCalendar::with(['exceptions' => fn ($q) => $q->orderBy('date')])->get(), 'policies' => SlaPolicy::with('calendar')->orderBy('name')->orderByDesc('version')->get()]);
    }

    /** Mỗi lần lưu tạo phiên bản mới. Ticket đang chạy giữ bản chụp cũ. */
    public function savePolicy(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'calendar_id' => ['required', 'integer', 'exists:business_calendars,id'],
            'hours' => ['required', 'array'], 'hours.*' => ['array'], 'hours.*.*' => ['nullable', 'numeric', 'min:0.05', 'max:2000'],
            'pause' => ['nullable', 'array'], 'pause.*' => ['array'], 'pause.*.*' => [Rule::in(array_keys(config('ticketing.waiting_reasons')))], 'restart_on_reopen' => ['boolean'],
        ]);
        $types = array_keys(config('ticketing.sla_types'));
        $targets = $pause = [];
        foreach (array_keys(config('ticketing.priorities')) as $priority) {
            foreach ($types as $type) {
                $hours = $data['hours'][$priority][$type] ?? null;
                $targets[$priority][$type] = $hours ? (int) round($hours * 3600) : null;
            }
        }
        foreach ($types as $type) {
            $pause[$type] = array_values($data['pause'][$type] ?? []);
        }
        if (! collect($targets)->flatten()->filter()->count()) {
            throw ValidationException::withMessages(['hours' => 'Hãy nhập ít nhất một mục tiêu.']);
        }
        $policy = DB::transaction(fn () => SlaPolicy::create([
            'name' => $data['name'], 'version' => (int) SlaPolicy::where('name', $data['name'])->lockForUpdate()->max('version') + 1, 'calendar_id' => $data['calendar_id'],
            'targets' => $targets, 'pause_reasons' => $pause, 'restart_on_reopen' => ! empty($data['restart_on_reopen']),
        ]));
        Audit::changes('sla_policy_created', $policy);

        return $this->done($request, ['message' => "Đã tạo {$policy->name} bản {$policy->version}. Bản này chỉ áp dụng sau khi được duyệt."]);
    }

    public function policyState(Request $request, SlaPolicy $policy)
    {
        $data = $request->validate(['operation' => ['required', Rule::in(['approve', 'default', 'undefault', 'disable'])]]);
        DB::transaction(function () use ($policy, $data, $request) {
            if ($data['operation'] === 'approve') {
                // Dịch vụ và khách đang dùng bản cũ chuyển sang bản mới cho ticket tạo sau này.
                $older = SlaPolicy::where('name', $policy->name)->where('version', '<', $policy->version)->pluck('id');
                $wasDefault = SlaPolicy::whereIn('id', $older)->where('is_default', true)->exists();
                DB::table('customers')->whereIn('sla_policy_id', $older)->update(['sla_policy_id' => $policy->id]);
                DB::table('services')->whereIn('sla_policy_id', $older)->update(['sla_policy_id' => $policy->id]);
                SlaPolicy::whereIn('id', $older)->update(['is_active' => false, 'is_default' => false]);
                $policy->update(['approved_by' => $request->user()->id, 'approved_at' => now(), 'is_active' => true, 'is_default' => $wasDefault]);
            } elseif ($data['operation'] === 'default') {
                abort_unless($policy->approved_at && $policy->is_active, 422);
                SlaPolicy::where('is_default', true)->update(['is_default' => false]);
                $policy->update(['is_default' => true]);
            } else {
                $policy->update($data['operation'] === 'undefault' ? ['is_default' => false] : ['is_active' => false, 'is_default' => false]);
            }
            Audit::log('sla_policy_'.$data['operation'], $policy, ['name' => $policy->name, 'version' => $policy->version]);
        });

        return $this->done($request, ['message' => 'Đã cập nhật chính sách.']);
    }

    public function saveCalendar(Request $request, ?BusinessCalendar $calendar = null)
    {
        $calendar ??= new BusinessCalendar;
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'is_24x7' => ['boolean'], 'days' => ['nullable', 'array'], 'days.*' => ['nullable', 'string', 'max:100']]);
        $weekly = [];
        foreach (range(1, 7) as $day) {
            $weekly[$day] = $this->hours($data['days'][$day] ?? '', "days.$day");
        }
        if (empty($data['is_24x7']) && ! array_filter($weekly)) {
            throw ValidationException::withMessages(['days' => 'Lịch cần ít nhất một ca làm việc.']);
        }
        $calendar->fill(['name' => $data['name'], 'timezone' => config('ticketing.timezone'), 'is_24x7' => ! empty($data['is_24x7']), 'weekly_hours' => $weekly])->save();
        Audit::changes('calendar_saved', $calendar);

        return $this->done($request, ['message' => 'Đã lưu lịch. Ticket đang chạy giữ lịch cũ đã chụp.']);
    }

    public function saveException(Request $request, BusinessCalendar $calendar)
    {
        if ($request->integer('delete_id')) {
            $exception = $calendar->exceptions()->findOrFail($request->integer('delete_id'));
            Audit::log('calendar_exception_deleted', $calendar, ['date' => $exception->date->format('Y-m-d'), 'name' => $exception->name]);
            $exception->delete();

            return $this->done($request, ['message' => 'Đã xóa ngày ngoại lệ.']);
        }
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'name' => ['required', 'string', 'max:255'], 'hours' => ['nullable', 'string', 'max:100']]);
        $exception = $calendar->exceptions()->updateOrCreate(['date' => $data['date']], ['name' => $data['name'], 'hours' => $this->hours($data['hours'] ?? '', 'hours') ?: null]);
        Audit::changes('calendar_exception_saved', $exception);

        return $this->done($request, ['message' => 'Đã lưu ngày ngoại lệ.']);
    }

    /** Đọc "08:30-12:00, 13:00-17:00". @return list<array{0: string, 1: string}> */
    private function hours(string $text, string $field): array
    {
        $result = [];
        $last = '00:00';
        foreach (array_filter(array_map('trim', explode(',', $text))) as $part) {
            if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)\s*[-–]\s*([01]\d|2[0-3]):([0-5]\d)$/u', $part, $m) || "$m[1]:$m[2]" < $last || "$m[3]:$m[4]" <= "$m[1]:$m[2]") {
                throw ValidationException::withMessages([$field => 'Giờ làm phải có dạng 08:30-12:00, 13:00-17:00 và không chồng nhau.']);
            }
            $result[] = ["$m[1]:$m[2]", $last = "$m[3]:$m[4]"];
        }

        return $result;
    }
}
