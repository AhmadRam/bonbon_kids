<?php

use Webkul\Notification\Contracts\PushSubscription as PushSubscriptionContract;
use Webkul\Notification\Models\PushSubscription;
use Webkul\Notification\Repositories\PushSubscriptionRepository;
use Webkul\User\Models\Admin;

it('persists and updates a push subscription for an admin via upsertForAdmin', function () {
    $admin = Admin::factory()->create();
    $repository = app(PushSubscriptionRepository::class);

    $endpoint = 'https://fcm.googleapis.com/fcm/send/test-endpoint-1';

    $created = $repository->upsertForAdmin($admin->id, [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => 'initial-public-key',
            'auth' => 'initial-auth-token',
        ],
        'contentEncoding' => 'aes128gcm',
        'user_agent' => 'Mozilla/5.0 Test Browser',
    ]);

    expect($created)->toBeInstanceOf(PushSubscriptionContract::class)
        ->and($created->admin_id)->toBe($admin->id)
        ->and($created->endpoint)->toBe($endpoint)
        ->and($created->endpoint_hash)->toBe(hash('sha256', $endpoint))
        ->and($created->public_key)->toBe('initial-public-key')
        ->and($created->auth_token)->toBe('initial-auth-token')
        ->and($created->content_encoding)->toBe('aes128gcm')
        ->and($created->user_agent)->toBe('Mozilla/5.0 Test Browser');

    $otherAdmin = Admin::factory()->create();

    $updated = $repository->upsertForAdmin($otherAdmin->id, [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => 'rotated-public-key',
            'auth' => 'rotated-auth-token',
        ],
        'content_encoding' => 'aesgcm',
        'user_agent' => 'Safari/17.0',
    ]);

    expect($updated->id)->toBe($created->id)
        ->and($updated->admin_id)->toBe($otherAdmin->id)
        ->and($updated->public_key)->toBe('rotated-public-key')
        ->and($updated->auth_token)->toBe('rotated-auth-token')
        ->and($updated->content_encoding)->toBe('aesgcm')
        ->and($updated->user_agent)->toBe('Safari/17.0')
        ->and(PushSubscription::where('endpoint_hash', hash('sha256', $endpoint))->count())->toBe(1);
});

it('scopes deletion by admin_id and accurately reports active status', function () {
    $owner = Admin::factory()->create();
    $otherAdmin = Admin::factory()->create();
    $repository = app(PushSubscriptionRepository::class);

    $endpoint = 'https://updates.push.services.mozilla.com/wpush/v2/test-endpoint-2';

    expect($repository->hasActiveForAdmin($owner->id))->toBeFalse();

    $repository->upsertForAdmin($owner->id, [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => 'owner-key',
            'auth' => 'owner-auth',
        ],
    ]);

    expect($repository->hasActiveForAdmin($owner->id))->toBeTrue()
        ->and($repository->hasActiveForAdmin($otherAdmin->id))->toBeFalse();

    $deletedByOther = $repository->deleteForAdminByEndpoint($otherAdmin->id, $endpoint);

    expect($deletedByOther)->toBe(0)
        ->and($repository->hasActiveForAdmin($owner->id))->toBeTrue();

    $deletedByOwner = $repository->deleteForAdminByEndpoint($owner->id, $endpoint);

    expect($deletedByOwner)->toBe(1)
        ->and($repository->hasActiveForAdmin($owner->id))->toBeFalse();
});

it('cascades subscription deletion when the owning admin is deleted', function () {
    $admin = Admin::factory()->create();
    $repository = app(PushSubscriptionRepository::class);

    $subscription = $repository->upsertForAdmin($admin->id, [
        'endpoint' => 'https://web.push.apple.com/test-cascade-endpoint',
        'keys' => [
            'p256dh' => 'apple-public-key',
            'auth' => 'apple-auth-token',
        ],
    ]);

    $this->assertDatabaseHas('push_subscriptions', [
        'id' => $subscription->id,
        'admin_id' => $admin->id,
    ]);

    $admin->delete();

    $this->assertDatabaseMissing('push_subscriptions', [
        'id' => $subscription->id,
    ]);
});
