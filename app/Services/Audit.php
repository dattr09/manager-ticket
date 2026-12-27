<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Support\SecretScrubber;
use Illuminate\Database\Eloquent\Model;

class Audit
{
    public static function log(string $action, ?Model $subject = null, array $data = [], ?int $userId = null): void
    {
        AuditLog::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'data' => SecretScrubber::scrubArray(array_diff_key($data, array_flip(['password', 'mfa_secret', 'remember_token'])))[0],
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'request_id' => app()->runningInConsole() ? null : request()->attributes->get('request_id'),
            'created_at' => now(),
        ]);
    }

    /** Ghi trường cũ và mới của bản ghi vừa lưu. */
    public static function changes(string $action, Model $model): void
    {
        $changes = array_diff_key($model->getChanges(), array_flip(['updated_at', 'password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'accounts', 'share_token']));
        self::log($action, $model, $model->wasRecentlyCreated ? ['new' => true] : ['changes' => $changes]);
    }
}
