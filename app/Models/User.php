<?php

namespace App\Models;

use App\Notifications\SetPasswordNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use Notifiable;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['name', 'email', 'password', 'is_active', 'all_customers', 'must_change_password', 'email_verified_at'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes'];

    protected $attributes = ['is_active' => true, 'all_customers' => false, 'must_change_password' => false];

    private ?array $roleCache = null;

    private ?array $permissionCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'mfa_confirmed_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'all_customers' => 'boolean',
            'must_change_password' => 'boolean',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
        ];
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_members')->withPivot('is_lead');
    }

    public function customerAccess(): HasMany
    {
        return $this->hasMany(CustomerAccess::class);
    }

    /** @return list<string> */
    public function roles(): array
    {
        return $this->roleCache ??= DB::table('user_roles')->where('user_id', $this->id)->pluck('role')->all();
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles(), true);
    }

    public function syncRoles(array $roles): void
    {
        DB::table('user_roles')->where('user_id', $this->id)->delete();
        DB::table('user_roles')->insert(array_map(fn ($role) => ['user_id' => $this->id, 'role' => $role], array_values(array_unique($roles))));
        $this->roleCache = $this->permissionCache = null;
    }

    public function allows(string $permission): bool
    {
        $this->permissionCache ??= $this->roles() === [] ? [] : DB::table('role_permissions')->whereIn('role', $this->roles())->distinct()->pluck('permission')->all();

        return $this->is_active && in_array($permission, $this->permissionCache, true);
    }

    public function needsMfa(): bool
    {
        return array_intersect($this->roles(), config('ticketing.mfa_required_roles')) !== [];
    }

    /** @return list<int>|null Danh sách khách được cấp quyền, null là mọi khách. */
    public function customerIds(): ?array
    {
        return $this->all_customers ? null : CustomerAccess::where('user_id', $this->id)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->pluck('customer_id')->all();
    }

    public function canSeeCustomer(?int $customerId): bool
    {
        $ids = $this->customerIds();

        return $ids === null || in_array($customerId, $ids, true);
    }

    /** @return list<int> */
    public function ledTeamIds(): array
    {
        return DB::table('team_members')->where('user_id', $this->id)->where('is_lead', true)->pluck('team_id')->all();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeWithPermission(Builder $query, string $permission): Builder
    {
        return $query->whereIn('users.id', DB::table('user_roles')->join('role_permissions', 'role_permissions.role', '=', 'user_roles.role')->where('permission', $permission)->select('user_id'));
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new SetPasswordNotification($token));
    }

    /** Thu hồi mọi phiên và mã đăng nhập ghi nhớ. */
    public function revokeSessions(?string $exceptSessionId = null): void
    {
        DB::table('sessions')->where('user_id', $this->id)->when($exceptSessionId, fn ($q) => $q->where('id', '<>', $exceptSessionId))->delete();
        $this->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
