<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Webkul\Notification\Jobs\SendOrderTelegramNotificationJob;
use Webkul\Notification\Services\TelegramOrderNotificationService;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderAddress;
use Webkul\Sales\Models\OrderPayment;
use Webkul\Sales\Repositories\OrderRepository;

it('reports unconfigured and skips sending when disabled or credentials are missing', function () {
    Http::fake();

    config([
        'telegram.orders.enabled' => false,
        'telegram.orders.bot_token' => '12345:TEST_TOKEN',
        'telegram.orders.chat_ids' => ['999999'],
    ]);

    $service = app(TelegramOrderNotificationService::class);

    expect($service->isConfigured())->toBeFalse()
        ->and($service->sendTestNotification())->toBe(['sent' => 0, 'failed' => 0]);

    config([
        'telegram.orders.enabled' => true,
        'telegram.orders.bot_token' => '',
        'telegram.orders.chat_ids' => ['999999'],
    ]);

    expect($service->isConfigured())->toBeFalse();

    Http::assertNothingSent();
});

it('sends formatted html order notifications to all configured telegram chats with escaped content', function () {
    Http::fake([
        'https://api.telegram.org/bot12345:ORDER_BOT_TOKEN/sendMessage' => Http::sequence()
            ->push(['ok' => true, 'result' => ['message_id' => 101]], 200)
            ->push(['ok' => true, 'result' => ['message_id' => 102]], 200),
    ]);

    config([
        'app.url' => 'https://bonbonkw.com',
        'telegram.orders.enabled' => true,
        'telegram.orders.bot_token' => '12345:ORDER_BOT_TOKEN',
        'telegram.orders.chat_ids' => ['111111', '-1002222222222'],
        'telegram.orders.locale' => 'ar',
        'telegram.orders.timezone' => 'Asia/Kuwait',
    ]);

    $order = Order::factory()->create([
        'increment_id' => '000901',
        'customer_first_name' => 'Ahmad <VIP>',
        'customer_last_name' => 'Al-Ali & Co',
        'grand_total' => 35.750,
        'base_grand_total' => 35.750,
        'base_currency_code' => 'KWD',
        'channel_currency_code' => 'KWD',
        'order_currency_code' => 'KWD',
    ]);

    OrderAddress::factory()->create([
        'order_id' => $order->id,
        'address_type' => OrderAddress::ADDRESS_TYPE_BILLING,
        'first_name' => 'Ahmad',
        'last_name' => 'Al-Ali',
        'phone' => '+96599998888',
    ]);

    OrderPayment::factory()->create([
        'order_id' => $order->id,
        'method' => 'cashondelivery',
        'method_title' => 'Cash On Delivery',
    ]);

    (new SendOrderTelegramNotificationJob($order->id))->handle(
        app(OrderRepository::class),
        app(TelegramOrderNotificationService::class)
    );

    Http::assertSentCount(2);

    Http::assertSent(function (Request $request) use ($order) {
        $data = $request->data();

        return $request->url() === 'https://api.telegram.org/bot12345:ORDER_BOT_TOKEN/sendMessage'
            && $data['chat_id'] === '111111'
            && $data['parse_mode'] === 'HTML'
            && str_contains($data['text'], '#000901')
            && str_contains($data['text'], 'Ahmad &lt;VIP&gt; Al-Ali &amp; Co')
            && str_contains($data['text'], '+96599998888')
            && str_contains($data['text'], 'Cash On Delivery')
            && str_contains($data['text'], route('admin.sales.orders.view', $order->id));
    });

    Http::assertSent(function (Request $request) {
        return $request->data()['chat_id'] === '-1002222222222';
    });
});

it('handles missing order and partial telegram delivery failures gracefully', function () {
    Http::fake([
        'https://api.telegram.org/bot12345:ORDER_BOT_TOKEN/sendMessage' => Http::sequence()
            ->push(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)
            ->push(['ok' => true, 'result' => ['message_id' => 205]], 200),
    ]);

    config([
        'telegram.orders.enabled' => true,
        'telegram.orders.bot_token' => '12345:ORDER_BOT_TOKEN',
        'telegram.orders.chat_ids' => ['bad-chat', 'valid-chat'],
        'telegram.orders.locale' => 'en',
    ]);

    // Missing order returns early without sending HTTP requests.
    (new SendOrderTelegramNotificationJob(999999999))->handle(
        app(OrderRepository::class),
        app(TelegramOrderNotificationService::class)
    );

    Http::assertNothingSent();

    // Partial failure continues delivering to remaining chat IDs.
    $result = app(TelegramOrderNotificationService::class)->sendTestNotification();

    expect($result)->toBe([
        'sent' => 1,
        'failed' => 1,
    ]);
});

it('runs the notification:telegram-test artisan command cleanly', function () {
    Http::fake([
        'https://api.telegram.org/bot12345:CMD_TOKEN/sendMessage' => Http::response([
            'ok' => true,
            'result' => ['message_id' => 301],
        ], 200),
    ]);

    config([
        'telegram.orders.enabled' => false,
        'telegram.orders.bot_token' => '',
        'telegram.orders.chat_ids' => [],
    ]);

    $this->artisan('notification:telegram-test')
        ->assertFailed();

    config([
        'telegram.orders.enabled' => true,
        'telegram.orders.bot_token' => '12345:CMD_TOKEN',
        'telegram.orders.chat_ids' => ['777888'],
    ]);

    $this->artisan('notification:telegram-test')
        ->assertSuccessful();

    Http::assertSentCount(1);
});
