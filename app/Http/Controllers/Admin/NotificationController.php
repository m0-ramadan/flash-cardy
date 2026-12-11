<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Notification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $admin = auth('admin')->user();
        $type = $request->string('type')->toString();
        $status = $request->string('status')->toString();

        $baseQuery = Notification::query()
            ->where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id);

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'unread' => (clone $baseQuery)->where('is_read', false)->count(),
            'orders' => (clone $baseQuery)->where('type', 'order')->count(),
            'payments' => (clone $baseQuery)->where('type', 'payment')->count(),
            'errors' => (clone $baseQuery)->where('type', 'error')->count(),
        ];

        $query = clone $baseQuery;

        if (in_array($type, ['order', 'payment', 'error', 'system'], true)) {
            $query->where('type', $type);
        }

        if ($status === 'unread') {
            $query->where('is_read', false);
        } elseif ($status === 'read') {
            $query->where('is_read', true);
        }

        $notifications = $query->latest('id')->paginate(20)->withQueryString();

        return view('Admin.notifications.index', compact('notifications', 'stats', 'type', 'status'));
    }

    public function read(Request $request, Notification $notification)
    {
        $admin = auth('admin')->user();

        if ($notification->notifiable_type !== Admin::class || (int) $notification->notifiable_id !== (int) $admin->id) {
            abort(403);
        }

        if (!$notification->is_read) {
            $notification->forceFill([
                'is_read' => true,
                'read_at' => now(),
            ])->save();
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        $url = is_array($notification->data) ? ($notification->data['url'] ?? null) : null;

        return redirect()->to($url ?: route('admin.notifications.index'));
    }

    public function markAllRead(Request $request)
    {
        $admin = auth('admin')->user();

        Notification::query()
            ->where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'تم تحديد جميع الإشعارات كمقروءة.');
    }

    public function destroy(Notification $notification)
    {
        $admin = auth('admin')->user();

        if ($notification->notifiable_type !== Admin::class || (int) $notification->notifiable_id !== (int) $admin->id) {
            abort(403);
        }

        $notification->delete();

        return back()->with('success', 'تم حذف الإشعار بنجاح.');
    }
}
