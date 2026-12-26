<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerAccess;
use App\Models\Team;
use App\Models\User;
use App\Services\Audit;
use App\Services\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users', ['users' => User::with('teams')->withCount('customerAccess')->orderByDesc('is_active')->orderBy('name')->get(), 'roles' => DB::table('user_roles')->get()->groupBy('user_id')]);
    }

    public function edit(?User $user = null)
    {
        $user ??= new User(['is_active' => true]);

        return view('admin.user', [
            'user' => $user, 'teams' => Team::orderBy('name')->get(), 'customers' => Customer::orderBy('name')->get(['id', 'name']),
            'memberships' => $user->exists ? $user->teams->keyBy('id') : collect(), 'access' => $user->exists ? $user->customerAccess()->get()->keyBy('customer_id') : collect(),
        ]);
    }

    public function save(Request $request, ?User $user = null)
    {
        $user ??= new User;
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users')->ignore($user->id)],
            'roles' => ['nullable', 'array'], 'roles.*' => [Rule::in(array_keys(config('ticketing.roles')))],
            'teams' => ['nullable', 'array'], 'teams.*' => ['integer', 'exists:teams,id'], 'leads' => ['nullable', 'array'], 'leads.*' => ['integer'],
            'customers' => ['nullable', 'array'], 'customers.*' => ['integer', 'exists:customers,id'], 'expires' => ['nullable', 'array'], 'expires.*' => ['nullable', 'date_format:Y-m-d'],
            'all_customers' => ['boolean'], 'is_active' => ['boolean'], 'email_verified' => ['boolean'],
            'temporary_password' => ['nullable', PasswordRule::min(10)->letters()->numbers()],
        ]);
        $active = ! empty($data['is_active']);
        $self = $user->exists && $user->id === $request->user()->id;
        if ($self && (! $active || ! in_array('admin', $data['roles'] ?? [], true))) {
            throw ValidationException::withMessages(['roles' => 'Bạn không thể tự khóa hoặc tự bỏ quyền quản trị của mình.']);
        }
        DB::transaction(function () use ($user, $data, $active, $request) {
            $before = $user->exists ? ['roles' => $user->roles(), 'customers' => $user->customerAccess()->pluck('customer_id')->all(), 'teams' => $user->teams()->pluck('teams.id')->all()] : null;
            $wasActive = $user->is_active;
            $user->fill(['name' => $data['name'], 'email' => $data['email'], 'is_active' => $active, 'all_customers' => ! empty($data['all_customers'])]);
            $user->email_verified_at = ! empty($data['email_verified']) ? ($user->isDirty('email') ? now() : ($user->email_verified_at ?? now())) : null;
            if (! empty($data['temporary_password'])) {
                $user->fill(['password' => $data['temporary_password'], 'must_change_password' => true]);
            } elseif (! $user->exists) {
                $user->password = Str::random(40);
            }
            $passwordChanged = $user->isDirty('password') && $user->exists;
            $user->save();
            Audit::changes('user_saved', $user);
            $user->syncRoles($data['roles'] ?? []);
            $leads = $data['leads'] ?? [];
            $user->teams()->sync(collect($data['teams'] ?? [])->mapWithKeys(fn ($id) => [$id => ['is_lead' => in_array($id, $leads)]]));
            CustomerAccess::where('user_id', $user->id)->whereNotIn('customer_id', $data['customers'] ?? [])->delete();
            foreach ($data['customers'] ?? [] as $id) {
                $expires = $data['expires'][$id] ?? null;
                CustomerAccess::updateOrCreate(['user_id' => $user->id, 'customer_id' => $id], ['expires_at' => $expires ? from_vn("$expires 23:59:59") : null, 'granted_by' => $request->user()->id]);
            }
            Audit::log('user_access_saved', $user, ['before' => $before, 'after' => ['roles' => $data['roles'] ?? [], 'customers' => $data['customers'] ?? [], 'all_customers' => $user->all_customers, 'teams' => $data['teams'] ?? [], 'leads' => $leads]]);
            if (($wasActive && ! $active) || $passwordChanged) {
                $user->revokeSessions();
            }
        });

        return $this->done($request, ['message' => 'Đã lưu tài khoản.'], route('admin.users.edit', $user));
    }

    public function invite(Request $request, User $user)
    {
        abort_unless($user->is_active, 422);
        $status = Password::sendResetLink(['email' => $user->email]);
        Audit::log('user_invited', $user);

        return $status === Password::RESET_LINK_SENT ? back()->with('success', 'Thư đặt mật khẩu đang chờ gửi.') : back()->with('error', 'Vừa gửi thư cho tài khoản này. Hãy chờ một phút rồi thử lại.');
    }

    public function resetMfa(Request $request, User $user, Mfa $mfa)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $mfa->disable($user);
        $user->revokeSessions($user->id === $request->user()->id ? $request->session()->getId() : null);
        Audit::log('mfa_reset_by_admin', $user);

        return back()->with('success', 'Đã đặt lại xác thực hai lớp và đăng xuất các phiên của người này.');
    }
}
