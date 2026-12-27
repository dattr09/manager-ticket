<?php

namespace App\Models;

use App\Notifications\SetPasswordNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Thành viên team Support. Dev không có tài khoản, chỉ mở link phiếu. */
class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'password', 'is_admin', 'is_active', 'must_change_password'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes'];

    protected $attributes = ['is_admin' => false, 'is_active' => true, 'must_change_password' => false];

    protected function casts(): array
    {
        return [
            'mfa_confirmed_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted:array',
        ];
    }

    public function needsMfa(): bool
    {
        return config('ticketing.mfa_required');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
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
