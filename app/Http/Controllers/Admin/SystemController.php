<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Audit;
use App\Services\SystemHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class SystemController extends Controller
{
    public function health(SystemHealth $health)
    {
        return view('admin.system', ['checks' => $health->checks()]);
    }

    /** Thử gửi tới hộp thư của chính quản trị viên hoặc địa chỉ trong danh sách thử. */
    public function testMail(Request $request)
    {
        $allowed = array_unique([$request->user()->email, ...array_filter(config('ticketing.mail.allowed_recipients'), fn ($a) => ! str_starts_with($a, '@'))]);
        $request->validate(['email' => ['required', 'in:'.implode(',', $allowed)]], ['email.in' => 'Chỉ thử gửi tới email của bạn hoặc hộp thư kiểm thử đã khai báo.']);
        try {
            Mail::raw('Thư kiểm tra cấu hình gửi mail của hệ thống ticket Cánh Cam.', fn ($m) => $m->to($request->input('email'))->subject('[Cánh Cam] Thư kiểm tra'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Máy chủ thư chưa nhận thư kiểm tra. Xem nhật ký ứng dụng để biết chi tiết.');
        }
        Audit::log('test_mail', null, ['to' => $request->input('email')]);

        return back()->with('success', 'Máy chủ thư đã nhận thư kiểm tra.');
    }

    public function audit(Request $request)
    {
        $request->validate(['action' => ['nullable', 'string', 'max:60']]);

        return view('admin.audit', [
            'logs' => AuditLog::with('user')->when($request->query('action'), fn ($q, $a) => $q->where('action', $a))->latest('id')->paginate(50)->withQueryString(),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
