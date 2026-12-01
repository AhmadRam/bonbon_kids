<?php

use Base64Url\Base64Url;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\VAPID;
use Webkul\Notification\Jobs\SendOrderPushNotificationJob;
use Webkul\Notification\Repositories\PushSubscriptionRepository;
use Webkul\Notification\Services\WebPushService;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderAddress;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\User\Models\Admin;

beforeEach(function () {
    $keys = VAPID::createVapidKeys();

    config([
        'webpush.vapid.subject' => 'mailto:admin@bonbonkw.com',
        'webpush.vapid.public_key' => $keys['publicKey'],
        'webpush.vapid.private_key' => $keys['privateKey'],
    ]);
});

it('sends new order push notification payload to all subscribed admins', function () {
    $adminOne = Admin::factory()->create();
    $adminTwo = Admin::factory()->create();
    Admin::factory()->create(); // Unsubscribed admin should receive nothing.

    $subscriptionRepo = app(PushSubscriptionRepository::class);

    foreach ([$adminOne, $adminTwo] as $index => $admin) {
        $clientKeys = VAPID::createVapidKeys();

        $subscriptionRepo->upsertForAdmin($admin->id, [
            'endpoint' => "https://push.example.test/admin-{$index}",
            'keys' => [
                'p256dh' => $clientKeys['publicKey'],
                'auth' => Base64Url::encode(random_bytes(16)),
            ],
            'contentEncoding' => 'aes128gcm',
        ]);
    }

    $order = Order::factory()->create([
        'increment_id' => '000789',
        'customer_first_name' => 'Fatima',
        'customer_last_name' => 'Al-Sabah',
        'grand_total' => 42.500,
        'base_grand_total' => 42.500,
        'base_currency_code' => 'KWD',
        'channel_currency_code' => 'KWD',
        'order_currency_code' => 'KWD',
    ]);

    $capturedPayload = null;
    $webPushMock = Mockery::mock(WebPushService::class);
    $webPushMock->shouldReceive('isConfigured')->once()->andReturn(true);
    $webPushMock->shouldReceive('sendToAllAdmins')
        ->once()
        ->withArgs(function (array $payload) use (&$capturedPayload) {
            $capturedPayload = $payload;

            return true;
        })
        ->andReturn(['sent' => 2, 'expired' => 0, 'failed' => 0]);

    (new SendOrderPushNotificationJob($order->id))->handle(
        app(OrderRepository::class),
        $webPushMock
    );

    $expectedTotal = core()->formatPrice((float) $order->grand_total, 'KWD');

    expect($capturedPayload)->toBeArray()
        ->and($capturedPayload['title'])->toContain('#000789')
        ->and($capturedPayload['body'])->toContain('Fatima Al-Sabah')
        ->and($capturedPayload['body'])->toContain($expectedTotal)
        ->and($capturedPayload['icon'])->toBe('/images/pwa-icon-192.png')
        ->and($capturedPayload['badge'])->toBe('/images/pwa-icon-192.png')
        ->and($capturedPayload['tag'])->toBe('order-000789')
        ->and($capturedPayload['data'])->toBe([
            'url' => route('admin.sales.orders.view', $order->id),
            'order_id' => $order->id,
            'increment_id' => '000789',
            'type' => 'new_order',
        ]);

    // Also run end-to-end through real WebPushService + PSR-18 MockHandler.
    $history = [];
    $mockHandler = new MockHandler([
        new Response(201),
        new Response(201),
    ]);
    $stack = HandlerStack::create($mockHandler);
    $stack->push(Middleware::history($history));
    $httpFactory = new HttpFactory;

    $realWebPushService = new WebPushService(
        $subscriptionRepo,
        new Client(['handler' => $stack]),
        $httpFactory,
        $httpFactory
    );

    (new SendOrderPushNotificationJob($order->id))->handle(
        app(OrderRepository::class),
        $realWebPushService
    );

    expect($history)->toHaveCount(2);
});

it('falls back cleanly for billing address name, guest customer, unknown currency, and missing order', function () {
    // 1. Missing order ID exits early without throwing or sending.
    $webPushMock = Mockery::mock(WebPushService::class);
    $webPushMock->shouldReceive('isConfigured')->once()->andReturn(true);
    $webPushMock->shouldNotReceive('sendToAllAdmins');

    (new SendOrderPushNotificationJob(999999999))->handle(
        app(OrderRepository::class),
        $webPushMock
    );

    // 2. Order with blank customer_first_name/last_name, billing address name, and unseeded currency.
    $orderWithBilling = Order::factory()->create([
        'increment_id' => '000790',
        'customer_first_name' => null,
        'customer_last_name' => null,
        'customer_email' => null,
        'grand_total' => 19.25,
        'base_currency_code' => 'ZZZ',
        'channel_currency_code' => 'ZZZ',
        'order_currency_code' => 'ZZZ',
    ]);

    OrderAddress::factory()->create([
        'order_id' => $orderWithBilling->id,
        'address_type' => OrderAddress::ADDRESS_TYPE_BILLING,
        'first_name' => 'Noura',
        'last_name' => 'Saleh',
    ]);

    $billingPayload = null;
    $billingWebPushMock = Mockery::mock(WebPushService::class);
    $billingWebPushMock->shouldReceive('isConfigured')->once()->andReturn(true);
    $billingWebPushMock->shouldReceive('sendToAllAdmins')
        ->once()
        ->withArgs(function (array $payload) use (&$billingPayload) {
            $billingPayload = $payload;

            return true;
        })
        ->andReturn(['sent' => 0, 'expired' => 0, 'failed' => 0]);

    (new SendOrderPushNotificationJob($orderWithBilling->id))->handle(
        app(OrderRepository::class),
        $billingWebPushMock
    );

    expect($billingPayload['body'])->toContain('Noura Saleh')
        ->and($billingPayload['body'])->toContain('19.25 ZZZ');

    // 3. Order with no customer name, no billing address, and no email falls back to translated Guest Customer.
    $guestOrder = Order::factory()->create([
        'increment_id' => '000791',
        'customer_first_name' => null,
        'customer_last_name' => null,
        'customer_email' => null,
        'grand_total' => 10.000,
        'base_currency_code' => 'KWD',
        'channel_currency_code' => 'KWD',
        'order_currency_code' => 'KWD',
    ]);

    $guestPayload = null;
    $guestWebPushMock = Mockery::mock(WebPushService::class);
    $guestWebPushMock->shouldReceive('isConfigured')->once()->andReturn(true);
    $guestWebPushMock->shouldReceive('sendToAllAdmins')
        ->once()
        ->withArgs(function (array $payload) use (&$guestPayload) {
            $guestPayload = $payload;

            return true;
        })
        ->andReturn(['sent' => 0, 'expired' => 0, 'failed' => 0]);

    (new SendOrderPushNotificationJob($guestOrder->id))->handle(
        app(OrderRepository::class),
        $guestWebPushMock
    );

    expect($guestPayload['body'])->toContain(__('notification::app.push.guest-customer'));
});
