<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function config(Request $request, WebPushService $webPush): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isAdmin(), 403);

        return response()->json([
            'enabled'    => $webPush->isConfigured(),
            'public_key' => $webPush->getPublicKey(),
            'count'      => PushSubscription::where('user_id', $user->id)->count(),
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isAdmin(), 403);

        $validated = $request->validate([
            'endpoint'         => 'required|url|max:2000',
            'keys.p256dh'      => 'required|string|max:255',
            'keys.auth'        => 'required|string|max:255',
            'content_encoding' => 'nullable|string|max:32',
        ]);

        $hash = hash('sha256', $validated['endpoint']);

        PushSubscription::updateOrCreate(
            ['endpoint_hash' => $hash],
            [
                'user_id'          => $user->id,
                'endpoint'         => $validated['endpoint'],
                'public_key'       => $validated['keys']['p256dh'],
                'auth_token'       => $validated['keys']['auth'],
                'content_encoding' => $validated['content_encoding'] ?? 'aes128gcm',
                'user_agent'       => substr((string) $request->userAgent(), 0, 255),
                'last_used_at'     => now(),
            ]
        );

        return response()->json(['status' => 'subscribed']);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isAdmin(), 403);

        $endpoint = (string) $request->input('endpoint', '');
        if ($endpoint !== '') {
            PushSubscription::where('user_id', $user->id)
                ->where('endpoint_hash', hash('sha256', $endpoint))
                ->delete();
        }

        return response()->json(['status' => 'unsubscribed']);
    }

    public function test(Request $request, WebPushService $webPush): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->isAdmin(), 403);

        if (!$webPush->isConfigured()) {
            return response()->json([
                'status'  => 'not_configured',
                'message' => 'VAPID key belum dikonfigurasi di server.',
            ], 422);
        }

        $sent = $webPush->sendToUser($user, [
            'title'       => '✅ Notifikasi M2B Portal Aktif',
            'body'        => 'Halo ' . $user->name . ', setiap chat WA masuk akan langsung muncul di layar perangkat ini.',
            'url'         => '/admin/mora-leads',
            'tag'         => 'm2b-push-test',
            'badge_count' => 1,
        ]);

        return response()->json([
            'status' => $sent > 0 ? 'sent' : 'no_subscription',
            'sent'   => $sent,
        ]);
    }
}
