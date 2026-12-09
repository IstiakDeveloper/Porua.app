<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MobileDeviceToken;
use App\Models\Notification;
use App\Support\MobilePortalResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tz = config('mobile.timezone', 'Asia/Dhaka');
        $category = $request->query('type');

        if (! Schema::hasTable('notifications')) {
            return response()->json([
                'data' => [],
                'unread_count' => 0,
                'meta' => [
                    'freshness_at' => now($tz)->toIso8601String(),
                    'request_id' => $request->attributes->get('request_id'),
                ],
            ]);
        }

        $query = Notification::query()
            ->where('user_id', $user->id)
            ->when($category && $category !== 'all', fn ($q) => $q->where('type', $category))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $paginator = $query->paginate(25);
        $unreadCount = Notification::query()
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->count();

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (Notification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'message' => $n->message,
                'data' => $n->data ?? [],
                'is_read' => (bool) $n->is_read,
                'read_at' => $n->read_at?->setTimezone($tz)->toIso8601String(),
                'created_at' => $n->created_at?->setTimezone($tz)->toIso8601String(),
            ])->values(),
            'unread_count' => $unreadCount,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'meta' => [
                'freshness_at' => now($tz)->toIso8601String(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $notification = Notification::query()
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (! $notification) {
            return MobilePortalResolver::errorResponse(
                'NOTIFICATION_NOT_FOUND',
                'Notification not found.',
                404,
                $request
            );
        }

        if (! $notification->is_read) {
            $notification->markAsRead();
        }

        return response()->json([
            'data' => ['id' => $notification->id, 'is_read' => true],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        Notification::query()
            ->where('user_id', $request->user()->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return response()->json([
            'data' => ['marked_all' => true],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }

    public function registerPushToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fcm_token' => 'required|string|max:512',
            'platform' => 'required|string|in:android,ios,web',
            'device_id' => 'nullable|string|max:128',
            'locale' => 'nullable|string|in:en,bn',
        ]);

        if (! Schema::hasTable('mobile_device_tokens')) {
            return response()->json(['data' => ['registered' => false]]);
        }

        $user = $request->user();
        $tokenId = $user->currentAccessToken()?->id;

        MobileDeviceToken::updateOrCreate(
            ['fcm_token' => $validated['fcm_token']],
            [
                'user_id' => $user->id,
                'personal_access_token_id' => $tokenId,
                'platform' => $validated['platform'],
                'device_id' => $validated['device_id'] ?? null,
                'locale' => $validated['locale'] ?? 'en',
                'last_seen_at' => now(),
            ]
        );

        return response()->json([
            'data' => ['registered' => true],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }

    public function unregisterPushToken(Request $request): JsonResponse
    {
        if (Schema::hasTable('mobile_device_tokens')) {
            $fcmToken = $request->input('fcm_token');
            $query = MobileDeviceToken::query()->where('user_id', $request->user()->id);

            if ($fcmToken) {
                $query->where('fcm_token', $fcmToken);
            } else {
                $tokenId = $request->user()->currentAccessToken()?->id;
                if ($tokenId) {
                    $query->where('personal_access_token_id', $tokenId);
                }
            }

            $query->delete();
        }

        return response()->json([
            'data' => ['unregistered' => true],
            'meta' => [
                'freshness_at' => now(config('mobile.timezone', 'Asia/Dhaka'))->toIso8601String(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
