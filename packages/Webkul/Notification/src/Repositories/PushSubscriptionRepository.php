<?php

namespace Webkul\Notification\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Webkul\Core\Eloquent\Repository;
use Webkul\Notification\Contracts\PushSubscription;

class PushSubscriptionRepository extends Repository
{
    /**
     * Disable repository query caching so subscription state is always fresh.
     *
     * @var array
     */
    protected $cacheOnly = [];

    /**
     * Specify Model class name.
     */
    public function model(): string
    {
        return PushSubscription::class;
    }

    /**
     * Create or update a push subscription for the given admin user.
     */
    public function upsertForAdmin(int $adminId, array $subscriptionData): PushSubscription
    {
        $endpoint = (string) ($subscriptionData['endpoint'] ?? '');
        $endpointHash = hash('sha256', $endpoint);
        $publicKey = (string) ($subscriptionData['public_key'] ?? $subscriptionData['keys']['p256dh'] ?? '');
        $authToken = (string) ($subscriptionData['auth_token'] ?? $subscriptionData['keys']['auth'] ?? '');
        $contentEncoding = (string) ($subscriptionData['content_encoding'] ?? $subscriptionData['contentEncoding'] ?? 'aesgcm');
        $userAgent = isset($subscriptionData['user_agent'])
            ? mb_substr((string) $subscriptionData['user_agent'], 0, 512)
            : null;

        return $this->model->newQuery()->updateOrCreate(
            ['endpoint_hash' => $endpointHash],
            [
                'admin_id' => $adminId,
                'endpoint' => $endpoint,
                'public_key' => $publicKey,
                'auth_token' => $authToken,
                'content_encoding' => $contentEncoding ?: 'aesgcm',
                'user_agent' => $userAgent,
            ]
        );
    }

    /**
     * Delete a push subscription owned by the given admin and endpoint.
     */
    public function deleteForAdminByEndpoint(int $adminId, string $endpoint): int
    {
        return (int) $this->model->newQuery()
            ->where('admin_id', $adminId)
            ->where('endpoint_hash', hash('sha256', $endpoint))
            ->delete();
    }

    /**
     * Determine whether the given admin has at least one active push subscription.
     */
    public function hasActiveForAdmin(int $adminId): bool
    {
        return $this->model->newQuery()
            ->where('admin_id', $adminId)
            ->exists();
    }

    /**
     * Get all push subscriptions for a given admin.
     */
    public function getForAdmin(int $adminId): Collection
    {
        return $this->model->newQuery()
            ->where('admin_id', $adminId)
            ->get();
    }

    /**
     * Delete any push subscription matching the given endpoint SHA-256 hash.
     */
    public function deleteByEndpointHash(string $endpointHash): int
    {
        return (int) $this->model->newQuery()
            ->where('endpoint_hash', $endpointHash)
            ->delete();
    }
}
