<?php

namespace Webkul\Notification\Console\Commands;

use Illuminate\Console\Command;
use Webkul\Notification\Services\TelegramOrderNotificationService;

class TestTelegramOrderNotification extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notification:telegram-test';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send a test order notification message to the configured Telegram orders bot/chat(s).';

    /**
     * Execute the console command.
     */
    public function handle(TelegramOrderNotificationService $telegramService): int
    {
        if (! $telegramService->isConfigured()) {
            $this->error('Telegram order notifications are not configured. Set TELEGRAM_ORDERS_ENABLED=true, TELEGRAM_ORDERS_BOT_TOKEN, and TELEGRAM_ORDERS_CHAT_IDS in .env.');

            return self::FAILURE;
        }

        $result = $telegramService->sendTestNotification();

        if ($result['sent'] > 0 && $result['failed'] === 0) {
            $this->info("Test Telegram notification sent successfully to {$result['sent']} chat(s).");

            return self::SUCCESS;
        }

        $this->warn("Telegram test result: sent={$result['sent']}, failed={$result['failed']}. Check logs for details.");

        return $result['sent'] > 0 ? self::SUCCESS : self::FAILURE;
    }
}
