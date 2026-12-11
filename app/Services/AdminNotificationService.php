<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class AdminNotificationService
{
    public static function notifyAdmins(string $title, string $message, string $type = 'system', array $data = []): void
    {
        try {
            $adminIds = Admin::query()->where('is_active', true)->pluck('id');
            if ($adminIds->isEmpty()) {
                $adminIds = Admin::query()->pluck('id');
            }

            if ($adminIds->isEmpty()) {
                return;
            }

            $now = now();
            $encodedData = !empty($data) ? json_encode($data, JSON_UNESCAPED_UNICODE) : null;
            $rows = [];

            foreach ($adminIds as $adminId) {
                $rows[] = [
                    'notifiable_type' => Admin::class,
                    'notifiable_id' => $adminId,
                    'title' => $title,
                    'message' => $message,
                    'type' => $type,
                    'data' => $encodedData,
                    'is_read' => false,
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            Notification::query()->insert($rows);
        } catch (\Throwable $e) {
            Log::warning('Failed to create admin notification', [
                'title' => $title,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function latestForAdmin(?Admin $admin, int $limit = 8): Collection
    {
        if (!$admin) {
            return collect();
        }

        return Notification::query()
            ->where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id)
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    public static function unreadCountForAdmin(?Admin $admin): int
    {
        if (!$admin) {
            return 0;
        }

        return Notification::query()
            ->where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id)
            ->where('is_read', false)
            ->count();
    }
}
