<?php

namespace App\Http\Controllers;

use App\Mail\RenewalDigest;
use App\Models\AuditLog;
use App\Models\DevGroup;
use App\Models\Setting;
use App\Models\User;
use App\Services\Audit;
use App\Services\DevAccess;
use App\Services\DevReport;
use App\Services\ImageCleaner;
use App\Services\IpAllowList;
use App\Services\Mfa;
use App\Services\RenewalReminder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SettingController extends Controller
{
    public function index(Request $request, RenewalReminder $reminder, ImageCleaner $cleaner, IpAllowList $ips)
    {
        $last = Setting::read('last_remind_at');
        $tick = from_vn(Setting::read('last_schedule_at'));

        return view('settings.index', [
            'users' => User::orderBy('is_dev')->orderByDesc('is_active')->orderBy('name')->get(), 'groups' => DevGroup::orderBy('code')->get(),
            'greeting' => Setting::read('report_greeting') ?: DevReport::GREETING, 'emails' => Setting::read('reminder_emails'), 'recipients' => $reminder->recipients(),
            'mailOff' => in_array(config('mail.default'), ['log', 'array'], true), 'lastRun' => $last ? from_vn($last) : null,
            'images' => $cleaner->total(), 'closed' => $cleaner->closed(), 'cleanable' => $cleaner->ready(), 'lastClean' => $cleaner->lastCleanedAt(), 'nextClean' => $cleaner->nextAutoAt(), 'scheduled' => $tick !== null && $tick->gt(now()->subMinutes(5)),
            'allowedIps' => Setting::read(IpAllowList::KEY), 'ipLimited' => (bool) $ips->ranges(), 'myIp' => $request->ip(), 'suggestIp' => IpAllowList::suggest($request->ip()), 'behindProxy' => IpAllowList::hiddenByProxy($request),
            'logs' => AuditLog::with('user')->latest('id')->limit(30)->get(),
        ]);
    }

    public function save(Request $request)
    {
        $data = $request->validate(['report_greeting' => ['required', 'string', 'max:500'], 'reminder_emails' => ['nullable', 'string', 'max:2000']]);
        foreach (preg_split('/[\s,;]+/', (string) $data['reminder_emails'], -1, PREG_SPLIT_NO_EMPTY) as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['reminder_emails' => "“{$email}” không phải địa chỉ email."]);
            }
        }
        foreach ($data as $key => $value) {
            Setting::put($key, $value);
        }
        Audit::log('settings_saved', null, $data);

        return $this->done($request, ['message' => 'Đã lưu cài đặt.'], route('settings'));
    }

    public function saveIps(Request $request, IpAllowList $list)
    {
        $data = $request->validate([IpAllowList::KEY => ['nullable', 'string', 'max:5000']]);
        $list->save($request, $data[IpAllowList::KEY] ?? null);
        Audit::log('allowed_ips_saved', null, ['ranges' => $list->ranges()]);

        return $this->done($request, ['message' => $list->ranges() ? 'Đã lưu. Chỉ các địa chỉ trong danh sách mở được website.' : 'Đã bỏ giới hạn. Ai cũng mở được trang đăng nhập và link gửi dev.'], route('settings'));
    }

    /** Dọn tay. Lần dọn tự động kế tiếp được tính lại từ đây. */
    public function cleanImages(Request $request, ImageCleaner $cleaner)
    {
        $done = $cleaner->clean('Dọn');

        return $this->done($request, ['message' => $done['count'] ? "Đã dọn {$done['count']} ảnh, giải phóng ".mb_size($done['size']).'.' : 'Không có ảnh nào cần dọn.'], route('settings'));
    }

    public function saveGroup(Request $request, ?DevGroup $group = null)
    {
        $group ??= new DevGroup;
        $request->merge(['code' => Str::upper(trim((string) $request->input('code')))]);
        $group->fill($request->validate(['code' => ['required', 'string', 'max:5', Rule::unique('dev_groups')->ignore($group->id)], 'name' => ['required', 'string', 'max:100'], 'is_active' => ['boolean']]))->save();
        Audit::changes('group_saved', $group);

        return $this->done($request, ['message' => 'Đã lưu mảng.'], route('settings'));
    }

    public function editUser(Request $request, DevAccess $access, ?User $user = null)
    {
        $user ??= new User(['is_dev' => $request->query('role') === 'dev', 'name' => mb_substr((string) $request->query('name'), 0, 255)]);

        return view('settings.user', ['user' => $user, 'devNames' => $access->namesWithoutAccount()]);
    }

    public function saveUser(Request $request, DevAccess $access, ?User $user = null)
    {
        $user ??= new User;
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'not_regex:/[,;]/'], 'email' => ['required', 'email:rfc', 'max:191', Rule::unique('users')->ignore($user->id)],
            'replaces' => ['nullable', 'string', Rule::in($access->namesWithoutAccount())],
            'role' => ['required', Rule::in(['support', 'admin', 'dev'])], 'is_active' => ['boolean'], 'temporary_password' => [$user->exists ? 'nullable' : 'required', PasswordRule::min(10)->letters()->numbers()],
        ]);
        if ($user->is($request->user()) && (! $request->boolean('is_active') || $data['role'] !== 'admin')) {
            throw ValidationException::withMessages(['role' => 'Bạn không thể tự khóa hoặc tự bỏ quyền quản trị của mình.']);
        }
        $dev = $data['role'] === 'dev';
        // Quyền của dev đi theo tên, nên tên dev không được trùng với tài khoản nào khác.
        if (User::whereKeyNot($user->id ?? 0)->when(! $dev, fn ($q) => $q->where('is_dev', true))->pluck('name')->contains(fn (string $name) => $access->same($name, $data['name']))) {
            throw ValidationException::withMessages(['name' => 'Đã có tài khoản tên này. Dev thấy khách theo tên, nên hãy thêm họ hoặc chữ để phân biệt.']);
        }
        $user->fill(['name' => Str::squish($data['name']), 'email' => $data['email'], 'is_admin' => $data['role'] === 'admin', 'is_dev' => $dev, 'is_active' => $request->boolean('is_active')]);
        if (! empty($data['temporary_password'])) {
            $user->fill(['password' => $data['temporary_password'], 'must_change_password' => true]);
        }
        if ($dev) {
            $user->forceFill(['mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_recovery_codes' => null]);
        }
        $revoke = $user->exists && ($user->isDirty(['password', 'is_dev']) || ($user->isDirty('is_active') && ! $user->is_active));
        // Tên ở khách và yêu cầu luôn theo tên tài khoản dev.
        $renamed = DB::transaction(function () use ($access, $user, $dev, $data) {
            $old = [$user->getOriginal('is_dev') ? $user->getOriginal('name') : null, $data['replaces'] ?? null, $user->name];
            $user->save();

            return $dev ? array_sum(array_map(fn (string $name) => $access->rename($name, $user->name), array_filter($old))) : 0;
        });
        Audit::changes('user_saved', $user);
        if ($revoke) {
            $user->revokeSessions();
        }

        return $this->done($request, ['message' => 'Đã lưu tài khoản.'.($renamed ? " Đã cập nhật tên dev ở $renamed khách và yêu cầu." : '')], route('settings'));
    }

    public function resetMfa(Request $request, User $user, Mfa $mfa)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $mfa->disable($user);
        $user->revokeSessions($user->is($request->user()) ? $request->session()->getId() : null);
        Audit::log('mfa_reset_by_admin', $user);

        return back()->with('success', 'Đã đặt lại xác thực hai lớp và đăng xuất các phiên của người này.');
    }

    public function testMail(Request $request)
    {
        try {
            Mail::to($request->user()->email)->send(new RenewalDigest(collect()));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Chưa gửi được thư: '.Str::limit($e->getMessage(), 200));
        }

        return back()->with('success', "Đã gửi thư thử tới {$request->user()->email}.");
    }
}
