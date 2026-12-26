<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Lệnh bị từ chối theo quy tắc nghiệp vụ. 409 là xung đột phiên bản hoặc bước, 422 là thiếu điều kiện. */
class BusinessException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly array $details = [])
    {
        parent::__construct($message);
    }

    public static function conflict(string $message, array $details = []): self
    {
        return new self($message, 409, $details);
    }

    public function report(): bool
    {
        return true; // Đã báo cho người dùng, không cần ghi log lỗi.
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage(), 'details' => $this->details], $this->status);
        }

        return back()->withInput($request->except(['_token', 'files', 'password']))
            ->with('error', $this->getMessage())->with('error_details', $this->details);
    }
}
