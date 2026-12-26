<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\IdempotencyKey;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Chạy lệnh ghi trong một giao dịch, chống gửi lặp theo (người, lệnh, khóa).
 * Khóa và kết quả được lưu cùng giao dịch, nên lệnh lỗi sẽ trả lại khóa.
 */
class Idempotency
{
    public function run(User $user, string $action, ?string $key, array $payload, Closure $command): array
    {
        return DB::transaction(function () use ($user, $action, $key, $payload, $command) {
            if (blank($key)) {
                return $command();
            }
            $hash = $this->fingerprint($payload);
            try {
                $record = IdempotencyKey::create(['actor_id' => $user->id, 'action' => $action, 'idempotency_key' => mb_substr($key, 0, 80), 'request_hash' => $hash]);
            } catch (UniqueConstraintViolationException) {
                $record = IdempotencyKey::where(['actor_id' => $user->id, 'action' => $action, 'idempotency_key' => mb_substr($key, 0, 80)])->lockForUpdate()->firstOrFail();
                if (! hash_equals($record->request_hash, $hash)) {
                    throw BusinessException::conflict('Thao tác này đã được gửi với nội dung khác. Hãy tải lại trang trước khi gửi tiếp.');
                }

                return [...$record->response, 'replayed' => true];
            }
            $response = $command();
            $record->update(['response' => $response]);

            return $response;
        }, 5); // MySQL có thể hủy một giao dịch do deadlock, chạy lại là an toàn vì chưa có gì được lưu.
    }

    private function fingerprint(array $payload): string
    {
        unset($payload['_token'], $payload['_idem'], $payload['_method']);
        array_walk_recursive($payload, function (&$value) {
            if ($value instanceof UploadedFile) {
                $value = $value->isValid() ? hash_file('sha256', $value->getRealPath()) : 'invalid';
            }
        });
        ksort($payload);

        return hash('sha256', json_encode($payload));
    }
}
