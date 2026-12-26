<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return view('notifications', ['notifications' => Notification::with('ticket')->where('user_id', $request->user()->id)->latest('id')->paginate(30)]);
    }

    public function poll(Request $request)
    {
        $query = Notification::where('user_id', $request->user()->id)->whereNull('read_at');

        return response()->json(['unread' => (clone $query)->count(), 'latest' => $query->latest('id')->first(['id', 'title'])]);
    }

    public function open(Request $request, Notification $notification)
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        $notification->update(['read_at' => $notification->read_at ?? now()]);

        return redirect($notification->url ?? route('notifications', absolute: false));
    }

    public function readAll(Request $request)
    {
        Notification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'Đã đánh dấu đã xem tất cả.');
    }
}
