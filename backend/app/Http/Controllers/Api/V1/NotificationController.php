<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dashboard notifications, har login role ke liye (patient, doctor,
 * admin). Har user sirf apni notifications dekhta/parhta hai.
 */
class NotificationController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $notifications = $user->appNotifications()
            ->latest()->orderByDesc('id')
            ->limit($data['per_page'] ?? 50)
            ->get()
            ->map(fn (AppNotification $n) => $this->notificationData($n))
            ->values();

        return $this->success([
            'notifications' => $notifications,
            'unread_count' => $user->appNotifications()->where('is_read', false)->count(),
        ], 'Notifications.');
    }

    public function readAll(Request $request): JsonResponse
    {
        $updated = $request->user()->appNotifications()
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        return $this->success([
            'updated' => $updated,
            'unread_count' => 0,
        ], 'All notifications marked as read.');
    }

    public function read(Request $request, AppNotification $notification): JsonResponse
    {
        if ($notification->user_id !== $request->user()->id) {
            return $this->error('Notification not found.', 404);
        }

        if (! $notification->is_read) {
            $notification->update(['is_read' => true, 'read_at' => now()]);
        }

        return $this->success(
            $this->notificationData($notification->fresh()),
            'Notification marked as read.',
        );
    }

    private function notificationData(AppNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'title_en' => $notification->title_en,
            'title_ur' => $notification->title_ur,
            'body_en' => $notification->body_en,
            'body_ur' => $notification->body_ur,
            'is_read' => (bool) $notification->is_read,
            'appointment_id' => $notification->appointment_id,
            'created_at' => $notification->created_at?->toISOString(),
        ];
    }
}
