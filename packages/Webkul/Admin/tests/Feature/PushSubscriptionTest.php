<?php

use Base64Url\Base64Url;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\VAPID;
use Webkul\Notification\Repositories\PushSubscriptionRepository;
use Webkul\Notification\Services\WebPushService;
use Webkul\User\Models\Admin;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

function samplePushPayload(string $endpoint = 'https://push.example.test/device-1'): array
{
    $keys = VAPID::createVapidKeys();

    return [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => $keys['publicKey'],
            'auth' => Base64Url::encode(random_bytes(16)),
        ],
        'contentEncoding' => 'aes128gcm',
    ];
}

it('rejects unauthenticated requests to push subscription routes', function () {
    $loginUrl = route('admin.session.create');

    getJson(route('admin.push_subscriptions.status'))->assertRedirect($loginUrl);
    postJson(route('admin.push_subscriptions.store'), [])->assertRedirect($loginUrl);
    deleteJson(route('admin.push_subscriptions.destroy'), [])->assertRedirect($loginUrl);
    postJson(route('admin.push_subscriptions.test'))->assertRedirect($loginUrl);
});

it('returns push configuration status for an authenticated admin', function () {
    $keys = VAPID::createVapidKeys();

    config([
        'webpush.vapid.public_key' => $keys['publicKey'],
        'webpush.vapid.private_key' => $keys['privateKey'],
    ]);

    $this->loginAsAdmin();

    getJson(route('admin.push_subscriptions.status'))
        ->assertOk()
        ->assertJson([
            'configured' => true,
            'vapid_public_key' => $keys['publicKey'],
            'subscribed' => false,
            'subscription_count' => 0,
        ]);
});

it('stores and removes push subscriptions scoped to the authenticated admin', function () {
    $admin = $this->loginAsAdmin();
    $otherAdmin = Admin::factory()->create();

    $payload = samplePushPayload('https://push.example.test/admin-device');

    postJson(route('admin.push_subscriptions.store'), $payload)
        ->assertCreated()
        ->assertJsonStructure(['message', 'subscription_id']);

    $this->assertDatabaseHas('push_subscriptions', [
        'admin_id' => $admin->id,
        'endpoint' => $payload['endpoint'],
        'endpoint_hash' => hash('sha256', $payload['endpoint']),
    ]);

    // Store another admin's subscription and ensure current admin cannot delete it.
    $otherPayload = samplePushPayload('https://push.example.test/other-admin-device');
    app(PushSubscriptionRepository::class)->upsertForAdmin($otherAdmin->id, $otherPayload);

    deleteJson(route('admin.push_subscriptions.destroy'), [
        'endpoint' => $otherPayload['endpoint'],
    ])
        ->assertOk()
        ->assertJson(['deleted' => 0]);

    $this->assertDatabaseHas('push_subscriptions', [
        'admin_id' => $otherAdmin->id,
        'endpoint' => $otherPayload['endpoint'],
    ]);

    // Delete own subscription.
    deleteJson(route('admin.push_subscriptions.destroy'), [
        'endpoint' => $payload['endpoint'],
    ])
        ->assertOk()
        ->assertJson(['deleted' => 1]);

    $this->assertDatabaseMissing('push_subscriptions', [
        'admin_id' => $admin->id,
        'endpoint' => $payload['endpoint'],
    ]);
});

it('validates push subscription payloads on store', function () {
    $this->loginAsAdmin();

    postJson(route('admin.push_subscriptions.store'), [
        'endpoint' => 'http://insecure.example.test/sub',
        'keys' => [],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['endpoint', 'keys.p256dh', 'keys.auth']);
});

it('rejects test push notification when vapid keys are not configured', function () {
    $this->loginAsAdmin();

    config([
        'webpush.vapid.public_key' => null,
        'webpush.vapid.private_key' => null,
    ]);

    postJson(route('admin.push_subscriptions.test'))
        ->assertUnprocessable();
});

it('rejects test push notification when admin has no active subscription', function () {
    $this->loginAsAdmin();

    $keys = VAPID::createVapidKeys();
    config([
        'webpush.vapid.public_key' => $keys['publicKey'],
        'webpush.vapid.private_key' => $keys['privateKey'],
    ]);

    postJson(route('admin.push_subscriptions.test'))
        ->assertUnprocessable();
});

it('sends a real encrypted test push notification to the authenticated admin', function () {
    $admin = $this->loginAsAdmin();

    $keys = VAPID::createVapidKeys();
    config([
        'webpush.vapid.subject' => 'mailto:admin@bonbonkw.com',
        'webpush.vapid.public_key' => $keys['publicKey'],
        'webpush.vapid.private_key' => $keys['privateKey'],
    ]);

    $repository = app(PushSubscriptionRepository::class);
    $repository->upsertForAdmin($admin->id, samplePushPayload('https://push.example.test/test-device'));

    $httpFactory = new HttpFactory;
    $service = new WebPushService(
        $repository,
        new Client(['handler' => HandlerStack::create(new MockHandler([new Response(201)]))]),
        $httpFactory,
        $httpFactory
    );

    $this->app->instance(WebPushService::class, $service);

    postJson(route('admin.push_subscriptions.test'))
        ->assertOk()
        ->assertJsonPath('result.sent', 1)
        ->assertJsonPath('result.expired', 0)
        ->assertJsonPath('result.failed', 0);
});

it('renders pwa manifest tags, push controls, and ios guidance in admin views', function () {
    $this->loginAsAdmin();

    $response = get(route('admin.notification.index'));

    $response->assertOk()
        ->assertSee('admin-manifest.json', false)
        ->assertSee('apple-mobile-web-app-capable', false)
        ->assertSee('v-push-notification-controls', false)
        ->assertSee(trans('admin::app.notifications.push.enable-btn'), false)
        ->assertSee(trans('admin::app.notifications.push.test-btn'), false)
        ->assertSee(trans('admin::app.notifications.push.ios-guide-title'), false);
});
