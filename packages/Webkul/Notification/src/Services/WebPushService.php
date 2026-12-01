<?php

namespace Webkul\Notification\Services;

use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Webkul\Notification\Repositories\PushSubscriptionRepository;

class WebPushService
{
    /**
     * Create a new WebPushService instance.
     */
    public function __construct(
        protected PushSubscriptionRepository $pushSubscriptionRepository,
        protected ?ClientInterface $httpClient = null,
        protected ?RequestFactoryInterface $requestFactory = null,
        protected ?StreamFactoryInterface $streamFactory = null,
    ) {}

    /**
     * Determine whether VAPID keys are configured.
     */
    public function isConfigured(): bool
    {
        return ! empty(config('webpush.vapid.public_key'))
            && ! empty(config('webpush.vapid.private_key'));
    }

    /**
     * Send a push notification payload to all active subscriptions for a single admin.
     *
     * @return array{sent: int, expired: int, failed: int}
     */
    public function sendToAdmin(int $adminId, array $payload): array
    {
        $subscriptions = $this->pushSubscriptionRepository->getForAdmin($adminId);

        return $this->sendToSubscriptions($subscriptions, $payload);
    }

    /**
     * Send a push notification payload to all admins with active subscriptions.
     *
     * @return array{sent: int, expired: int, failed: int}
     */
    public function sendToAllAdmins(array $payload): array
    {
        $subscriptions = $this->pushSubscriptionRepository->getModel()->newQuery()->get();

        return $this->sendToSubscriptions($subscriptions, $payload);
    }

    /**
     * Send a push notification payload to a collection of subscriptions and clean up expired entries.
     *
     * @return array{sent: int, expired: int, failed: int}
     */
    protected function sendToSubscriptions(iterable $subscriptions, array $payload): array
    {
        $results = [
            'sent' => 0,
            'expired' => 0,
            'failed' => 0,
        ];

        $subscriptionList = [];

        foreach ($subscriptions as $subscription) {
            $subscriptionList[] = $subscription;
        }

        if (empty($subscriptionList) || ! $this->isConfigured()) {
            return $results;
        }

        try {
            $encodedPayload = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $webPush = $this->createWebPushClient();
        } catch (\Throwable $e) {
            Log::error('WebPush: Failed to initialize WebPush client or encode payload.', [
                'error' => $e->getMessage(),
            ]);

            $results['failed'] = count($subscriptionList);

            return $results;
        }

        $queuedCount = 0;

        foreach ($subscriptionList as $subscription) {
            try {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $subscription->endpoint,
                        'publicKey' => $subscription->public_key,
                        'authToken' => $subscription->auth_token,
                        'contentEncoding' => $subscription->content_encoding ?: 'aesgcm',
                    ]),
                    $encodedPayload
                );

                $queuedCount++;
            } catch (\Throwable $e) {
                $results['failed']++;

                Log::warning('WebPush: Failed to queue push notification.', [
                    'subscription_id' => $subscription->id ?? null,
                    'endpoint' => $subscription->endpoint ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($queuedCount === 0) {
            return $results;
        }

        try {
            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) {
                    $results['sent']++;

                    continue;
                }

                if ($report->isSubscriptionExpired()) {
                    $results['expired']++;

                    $this->pushSubscriptionRepository->deleteByEndpointHash(
                        hash('sha256', $report->getEndpoint())
                    );

                    continue;
                }

                $results['failed']++;

                Log::warning('WebPush: Push delivery failed.', [
                    'endpoint' => $report->getEndpoint(),
                    'reason' => $report->getReason(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('WebPush: Error flushing push notifications.', [
                'error' => $e->getMessage(),
            ]);

            $accounted = $results['sent'] + $results['expired'] + $results['failed'];
            $results['failed'] += max(0, count($subscriptionList) - $accounted);
        }

        return $results;
    }

    /**
     * Create the underlying Minishlink WebPush client instance.
     */
    protected function createWebPushClient(): WebPush
    {
        return new WebPush(
            [
                'VAPID' => [
                    'subject' => (string) config('webpush.vapid.subject', 'mailto:admin@bonbonkw.com'),
                    'publicKey' => (string) config('webpush.vapid.public_key'),
                    'privateKey' => (string) config('webpush.vapid.private_key'),
                ],
            ],
            [],
            $this->httpClient,
            $this->requestFactory,
            $this->streamFactory
        );
    }
}
