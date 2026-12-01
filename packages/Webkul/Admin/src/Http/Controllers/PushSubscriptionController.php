<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Webkul\Notification\Repositories\PushSubscriptionRepository;
use Webkul\Notification\Services\WebPushService;

class PushSubscriptionController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected PushSubscriptionRepository $pushSubscriptionRepository,
        protected WebPushService $webPushService
    ) {}

    /**
     * Return the current admin's Web Push configuration and subscription status.
     */
    public function status(): JsonResponse
    {
        $admin = auth()->guard('admin')->user();

        $subscriptions = $this->pushSubscriptionRepository->getForAdmin((int) $admin->id);

        return response()->json([
            'configured' => $this->webPushService->isConfigured(),
            'vapid_public_key' => config('webpush.vapid.public_key'),
            'subscribed' => $subscriptions->isNotEmpty(),
            'subscription_count' => $subscriptions->count(),
        ]);
    }

    /**
     * Store or update a Web Push subscription for the authenticated admin.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:512'],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ]);

        $admin = auth()->guard('admin')->user();

        $subscription = $this->pushSubscriptionRepository->upsertForAdmin((int) $admin->id, [
            'endpoint' => $validated['endpoint'],
            'keys' => $validated['keys'],
            'contentEncoding' => $validated['contentEncoding'] ?? 'aesgcm',
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'message' => trans('admin::app.notifications.push.subscribed-success'),
            'subscription_id' => $subscription->id,
        ], 201);
    }

    /**
     * Remove a Web Push subscription for the authenticated admin.
     */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:512'],
        ]);

        $admin = auth()->guard('admin')->user();

        $deleted = $this->pushSubscriptionRepository->deleteForAdminByEndpoint(
            (int) $admin->id,
            $validated['endpoint']
        );

        return response()->json([
            'message' => trans('admin::app.notifications.push.unsubscribed-success'),
            'deleted' => $deleted,
        ]);
    }

    /**
     * Send a test Web Push notification to the authenticated admin's active devices.
     */
    public function sendTest(): JsonResponse
    {
        if (! $this->webPushService->isConfigured()) {
            return response()->json([
                'message' => trans('admin::app.notifications.push.not-configured'),
            ], 422);
        }

        $admin = auth()->guard('admin')->user();

        if (! $this->pushSubscriptionRepository->hasActiveForAdmin((int) $admin->id)) {
            return response()->json([
                'message' => trans('admin::app.notifications.push.no-subscription'),
            ], 422);
        }

        $result = $this->webPushService->sendToAdmin((int) $admin->id, [
            'title' => (string) trans('admin::app.notifications.push.test-title'),
            'body' => (string) trans('admin::app.notifications.push.test-body'),
            'icon' => '/images/pwa-icon-192.png',
            'badge' => '/images/pwa-icon-192.png',
            'tag' => 'admin-test-notification',
            'data' => [
                'url' => route('admin.dashboard.index'),
                'type' => 'test',
            ],
        ]);

        if ($result['sent'] > 0) {
            return response()->json([
                'message' => trans('admin::app.notifications.push.test-sent'),
                'result' => $result,
            ]);
        }

        return response()->json([
            'message' => trans('admin::app.notifications.push.test-failed'),
            'result' => $result,
        ], 422);
    }
}
