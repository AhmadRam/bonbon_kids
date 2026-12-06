<?php

namespace Webkul\Notification\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Webkul\Notification\Services\TelegramOrderNotificationService;
use Webkul\Sales\Repositories\OrderRepository;

class SendOrderTelegramNotificationJob implements ShouldQueue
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
    public int $timeout = 30;

    /**
     * Create a new job instance.
     */
    public function __construct(public int $orderId)
    {
        $this->onQueue('default');
    }

    /**
     * Execute the job to send Telegram notifications for the newly created order.
     */
    public function handle(
        OrderRepository $orderRepository,
        TelegramOrderNotificationService $telegramService
    ): void {
        if (! $telegramService->isConfigured()) {
            return;
        }

        $order = $orderRepository->find($this->orderId);

        if (! $order) {
            Log::warning("TelegramOrders: Order #{$this->orderId} not found for Telegram notification.");

            return;
        }

        $order->loadMissing(['items', 'payment', 'addresses']);

        $telegramService->sendOrderNotification($order);
    }
}
