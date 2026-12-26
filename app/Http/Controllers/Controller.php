<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    /** Trả JSON cho API nội bộ, trả trang kèm thông báo cho biểu mẫu. */
    protected function done(Request $request, array $result, ?string $to = null, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->hasHeader('X-Form')) {
            return response()->json($result, $status);
        }
        $request->session()->flash('success', $result['message'] ?? 'Đã lưu.');
        $request->session()->flash('warning', $result['warning'] ?? null);

        return $this->go($request, $to ?? url()->previous());
    }

    /** Biểu mẫu gửi bằng JavaScript nhận địa chỉ để chuyển trang, biểu mẫu thường được chuyển hướng ngay. */
    protected function go(Request $request, string $to): JsonResponse|RedirectResponse
    {
        return $request->hasHeader('X-Form') ? response()->json(['redirect' => $to]) : redirect($to);
    }

    protected function key(Request $request): ?string
    {
        return $request->header('Idempotency-Key') ?: $request->input('_idem');
    }
}
