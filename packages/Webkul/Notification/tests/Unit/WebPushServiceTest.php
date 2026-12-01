<?php

use Base64Url\Base64Url;
use Brick\Math\Internal\Calculator\BcMathCalculator;
use Brick\Math\Internal\CalculatorRegistry;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\VAPID;
use Webkul\Notification\Repositories\PushSubscriptionRepository;
use Webkul\Notification\Services\WebPushService;
use Webkul\User\Models\Admin;

beforeEach(function () {
    $keys = VAPID::createVapidKeys();

    config([
        'webpush.vapid.subject' => 'mailto:admin@bonbonkw.com',
        'webpush.vapid.public_key' => $keys['publicKey'],
        'webpush.vapid.private_key' => $keys['privateKey'],
    ]);
});

function createValidSubscriptionPayload(string $endpoint): array
{
    $clientKeys = VAPID::createVapidKeys();

    return [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => $clientKeys['publicKey'],
            'auth' => Base64Url::encode(random_bytes(16)),
        ],
        'contentEncoding' => 'aes128gcm',
    ];
}

it('reports configuration state and skips sending when vapid keys are missing', function () {
    $admin = Admin::factory()->create();
    $repository = app(PushSubscriptionRepository::class);
    $repository->upsertForAdmin($admin->id, createValidSubscriptionPayload('https://push.example.test/unconfigured'));

    config([
        'webpush.vapid.public_key' => null,
        'webpush.vapid.private_key' => null,
    ]);

    $history = [];
    $mockHandler = new MockHandler([]);
    $stack = HandlerStack::create($mockHandler);
    $stack->push(Middleware::history($history));

    $httpFactory = new HttpFactory;
    $service = new WebPushService(
        $repository,
        new Client(['handler' => $stack]),
        $httpFactory,
        $httpFactory
    );

    expect($service->isConfigured())->toBeFalse()
        ->and($service->sendToAllAdmins(['title' => 'Test']))->toBe([
            'sent' => 0,
            'expired' => 0,
            'failed' => 0,
        ])
        ->and($history)->toBeEmpty();
});

it('sends encrypted notifications and automatically deletes expired 404 and 410 subscriptions', function () {
    $adminOne = Admin::factory()->create();
    $adminTwo = Admin::factory()->create();
    $repository = app(PushSubscriptionRepository::class);

    $validSub = $repository->upsertForAdmin($adminOne->id, createValidSubscriptionPayload('https://push.example.test/sub-201'));
    $goneSub = $repository->upsertForAdmin($adminOne->id, createValidSubscriptionPayload('https://push.example.test/sub-410'));
    $notFoundSub = $repository->upsertForAdmin($adminTwo->id, createValidSubscriptionPayload('https://push.example.test/sub-404'));
    $serverErrorSub = $repository->upsertForAdmin($adminTwo->id, createValidSubscriptionPayload('https://push.example.test/sub-500'));

    $history = [];
    $mockHandler = new MockHandler([
        new Response(201),
        new Response(410),
        new Response(404),
        new Response(500, [], 'Temporary error'),
    ]);

    $stack = HandlerStack::create($mockHandler);
    $stack->push(Middleware::history($history));

    $httpFactory = new HttpFactory;
    $service = new WebPushService(
        $repository,
        new Client(['handler' => $stack]),
        $httpFactory,
        $httpFactory
    );

    expect($service->isConfigured())->toBeTrue();

    $summary = $service->sendToAllAdmins([
        'title' => 'New Order #1001',
        'body' => 'Sara Ali — KWD 25.000',
        'icon' => '/images/pwa-icon-192.png',
        'badge' => '/images/pwa-icon-192.png',
        'tag' => 'order-1001',
        'data' => [
            'url' => 'http://localhost/admin/sales/orders/view/1',
            'order_id' => 1,
            'increment_id' => '1001',
            'type' => 'new_order',
        ],
    ]);

    expect($summary)->toBe([
        'sent' => 1,
        'expired' => 2,
        'failed' => 1,
    ]);

    expect($history)->toHaveCount(4);

    foreach ($history as $transaction) {
        $request = $transaction['request'];
        expect($request->getMethod())->toBe('POST')
            ->and($request->getHeaderLine('Authorization'))->toContain('vapid ')
            ->and((string) $request->getBody())->not->toBeEmpty();
    }

    $this->assertDatabaseHas('push_subscriptions', ['id' => $validSub->id]);
    $this->assertDatabaseHas('push_subscriptions', ['id' => $serverErrorSub->id]);
    $this->assertDatabaseMissing('push_subscriptions', ['id' => $goneSub->id]);
    $this->assertDatabaseMissing('push_subscriptions', ['id' => $notFoundSub->id]);
});

it('targets only the specified admin when calling sendToAdmin', function () {
    $targetAdmin = Admin::factory()->create();
    $otherAdmin = Admin::factory()->create();
    $repository = app(PushSubscriptionRepository::class);

    $repository->upsertForAdmin($targetAdmin->id, createValidSubscriptionPayload('https://push.example.test/target-admin'));
    $repository->upsertForAdmin($otherAdmin->id, createValidSubscriptionPayload('https://push.example.test/other-admin'));

    $history = [];
    $mockHandler = new MockHandler([
        new Response(201),
    ]);

    $stack = HandlerStack::create($mockHandler);
    $stack->push(Middleware::history($history));

    $httpFactory = new HttpFactory;
    $service = new WebPushService(
        $repository,
        new Client(['handler' => $stack]),
        $httpFactory,
        $httpFactory
    );

    $summary = $service->sendToAdmin($targetAdmin->id, [
        'title' => 'Test Push',
        'body' => 'Targeted admin only',
    ]);

    expect($summary)->toBe([
        'sent' => 1,
        'expired' => 0,
        'failed' => 0,
    ])
        ->and($history)->toHaveCount(1)
        ->and((string) $history[0]['request']->getUri())->toBe('https://push.example.test/target-admin');
});

it('encrypts payloads and signs vapid headers using bcmath when ext-gmp is absent', function () {
    CalculatorRegistry::set(new BcMathCalculator);

    try {
        $keys = VAPID::createVapidKeys();

        config([
            'webpush.vapid.subject' => 'mailto:admin@bonbonkw.com',
            'webpush.vapid.public_key' => $keys['publicKey'],
            'webpush.vapid.private_key' => $keys['privateKey'],
        ]);

        $admin = Admin::factory()->create();
        $repository = app(PushSubscriptionRepository::class);
        $repository->upsertForAdmin($admin->id, createValidSubscriptionPayload('https://push.example.test/bcmath-only'));

        $mockHandler = new MockHandler([new Response(201)]);
        $httpFactory = new HttpFactory;

        $service = new WebPushService(
            $repository,
            new Client(['handler' => HandlerStack::create($mockHandler)]),
            $httpFactory,
            $httpFactory
        );

        $summary = $service->sendToAdmin($admin->id, [
            'title' => 'BCMath Test',
            'body' => 'Works without gmp',
        ]);

        expect($summary)->toBe([
            'sent' => 1,
            'expired' => 0,
            'failed' => 0,
        ]);
    } finally {
        CalculatorRegistry::set(null);
    }
});
