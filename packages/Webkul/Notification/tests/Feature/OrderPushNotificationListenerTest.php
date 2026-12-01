<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Webkul\Notification\Jobs\SendOrderPushNotificationJob;
use Webkul\Notification\Services\WebPushService;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderPayment;

it('preserves database notification creation and dispatches SendOrderPushNotificationJob afterCommit on order creation', function () {
    Mail::fake();
    Bus::fake([SendOrderPushNotificationJob::class]);

    $order = Order::factory()->create([
        'base_currency_code' => 'KWD',
        'channel_currency_code' => 'KWD',
        'order_currency_code' => 'KWD',
        'customer_first_name' => 'Amina',
        'customer_last_name' => 'Hassan',
    ]);

    OrderPayment::factory()->create([
        'order_id' => $order->id,
        'method' => 'moneytransfer',
    ]);

    Event::dispatch('checkout.order.save.after', $order);

    $this->assertDatabaseHas('notifications', [
        'type' => 'order',
        'order_id' => $order->id,
    ]);

    Bus::assertDispatched(SendOrderPushNotificationJob::class, function (SendOrderPushNotificationJob $job) use ($order) {
        return $job->orderId === (int) $order->id
            && $job->afterCommit === true
            && $job->queue === 'default';
    });
});

it('does not execute afterCommit push job when the surrounding transaction rolls back', function () {
    Mail::fake();

    $webPushSpy = Mockery::mock(WebPushService::class);
    $webPushSpy->shouldReceive('isConfigured')->andReturn(true);
    $webPushSpy->shouldNotReceive('sendToAllAdmins');
    $this->app->instance(WebPushService::class, $webPushSpy);

    $order = Order::factory()->create([
        'base_currency_code' => 'KWD',
        'channel_currency_code' => 'KWD',
        'order_currency_code' => 'KWD',
    ]);

    OrderPayment::factory()->create([
        'order_id' => $order->id,
        'method' => 'moneytransfer',
    ]);

    DB::beginTransaction();

    try {
        Event::dispatch('checkout.order.save.after', $order);
    } finally {
        DB::rollBack();
    }

    expect(true)->toBeTrue();
});
