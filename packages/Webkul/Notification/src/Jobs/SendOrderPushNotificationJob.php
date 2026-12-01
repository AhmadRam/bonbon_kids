<?php

namespace Webkul\Notification\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Webkul\Notification\Services\WebPushService;
use Webkul\Sales\Repositories\OrderRepository;

class SendOrderPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 60;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $orderId)
    {
        $this->onQueue('default');
    }

    /**
     * Execute the job to send Web Push notifications for the newly created order.
     */
    public function handle(OrderRepository $orderRepository, WebPushService $webPushService): void
    {
        if (! $webPushService->isConfigured()) {
            return;
        }

        $order = $orderRepository->find($this->orderId);

        if (! $order) {
            Log::warning("WebPush: Order #{$this->orderId} not found for push notification.");

            return;
        }

        $customerName = trim((string) $order->customer_full_name);

        if ($customerName === '') {
            $billingAddress = $order->billing_address;
            $customerName = trim((string) (($billingAddress?->first_name ?? '').' '.($billingAddress?->last_name ?? '')));
        }

        if ($customerName === '') {
            $customerName = trim((string) ($order->customer_email ?? ''));
        }

        if ($customerName === '') {
            $customerName = (string) __('notification::app.push.guest-customer');
        }

        $currencyCode = $order->order_currency_code ?: $order->base_currency_code;

        try {
            $formattedTotal = core()->formatPrice((float) $order->grand_total, $currencyCode);
        } catch (\Throwable) {
            $formattedTotal = trim(number_format((float) $order->grand_total, 2).' '.($currencyCode ?? ''));
        }

        $incrementId = (string) ($order->increment_id ?? $order->id);

        $payload = [
            'title' => (string) __('notification::app.push.new-order-title', [
                'increment_id' => $incrementId,
            ]),
            'body' => (string) __('notification::app.push.new-order-body', [
                'customer' => $customerName,
                'total' => $formattedTotal,
            ]),
            'icon' => '/images/pwa-icon-192.png',
            'badge' => '/images/pwa-icon-192.png',
            'tag' => "order-{$incrementId}",
            'data' => [
                'url' => route('admin.sales.orders.view', $order->id),
                'order_id' => (int) $order->id,
                'increment_id' => $incrementId,
                'type' => 'new_order',
            ],
        ];

        $webPushService->sendToAllAdmins($payload);
    }
}
