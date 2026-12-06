<?php

namespace Webkul\Notification\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\Sales\Contracts\Order as OrderContract;

class TelegramOrderNotificationService
{
    /**
     * Determine whether Telegram order notifications are enabled and configured.
     */
    public function isConfigured(): bool
    {
        return (bool) config('telegram.orders.enabled', false)
            && ! empty(config('telegram.orders.bot_token'))
            && ! empty($this->getChatIds());
    }

    /**
     * Get the normalized list of target Telegram chat IDs.
     *
     * @return array<int, string>
     */
    public function getChatIds(): array
    {
        $chatIds = config('telegram.orders.chat_ids', []);

        if (is_string($chatIds)) {
            $chatIds = explode(',', $chatIds);
        }

        if (! is_array($chatIds)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($id): string => trim((string) $id),
            $chatIds
        )));
    }

    /**
     * Format and send a Telegram notification for a newly created order.
     *
     * @return array{sent: int, failed: int}
     */
    public function sendOrderNotification(OrderContract $order): array
    {
        if (! $this->isConfigured()) {
            return ['sent' => 0, 'failed' => 0];
        }

        $formatted = $this->formatOrderMessage($order);

        return $this->sendHtmlMessage(
            $formatted['text'],
            $formatted['reply_markup']
        );
    }

    /**
     * Send a test Telegram notification to verify bot token and chat IDs.
     *
     * @return array{sent: int, failed: int}
     */
    public function sendTestNotification(): array
    {
        if (! $this->isConfigured()) {
            return ['sent' => 0, 'failed' => 0];
        }

        $locale = $this->getLocale();
        $dashboardUrl = route('admin.dashboard.index');

        $lines = [
            '✅ <b>'.e((string) __('notification::app.telegram.test-title', [], $locale)).'</b>',
            '',
            e((string) __('notification::app.telegram.test-body', [], $locale)),
            '',
            '🔗 <a href="'.e($dashboardUrl).'">'.e((string) __('notification::app.telegram.open-dashboard', [], $locale)).'</a>',
        ];

        $replyMarkup = $this->buildInlineUrlButton(
            (string) __('notification::app.telegram.open-dashboard', [], $locale),
            $dashboardUrl
        );

        return $this->sendHtmlMessage(implode("\n", $lines), $replyMarkup);
    }

    /**
     * Build the HTML Telegram message and optional inline keyboard for an order.
     *
     * @return array{text: string, order_url: string, reply_markup: ?array<string, mixed>}
     */
    public function formatOrderMessage(OrderContract $order): array
    {
        $locale = $this->getLocale();
        $incrementId = (string) ($order->increment_id ?? $order->id);
        $customerName = $this->resolveCustomerName($order, $locale);
        $phone = $this->resolveCustomerPhone($order);
        $formattedTotal = $this->formatOrderTotal($order);
        $paymentTitle = $this->resolvePaymentTitle($order);
        $orderUrl = route('admin.sales.orders.view', $order->id);

        $lines = [
            '🛍️ <b>'.e((string) __('notification::app.telegram.new-order-title', ['increment_id' => $incrementId], $locale)).'</b>',
            '',
            '👤 <b>'.e((string) __('notification::app.telegram.customer', [], $locale)).':</b> '.e($customerName),
        ];

        if ($phone !== '') {
            $lines[] = '📞 <b>'.e((string) __('notification::app.telegram.phone', [], $locale)).':</b> '.e($phone);
        }

        $lines[] = '💰 <b>'.e((string) __('notification::app.telegram.total', [], $locale)).':</b> <b>'.e($formattedTotal).'</b>';

        if ($paymentTitle !== '') {
            $lines[] = '💳 <b>'.e((string) __('notification::app.telegram.payment-method', [], $locale)).':</b> '.e($paymentTitle);
        }

        $items = $order->items ?? collect();

        if ($items->isNotEmpty()) {
            $totalQty = (int) ($order->total_qty_ordered ?: $items->sum('qty_ordered'));
            $lines[] = '';
            $lines[] = '📦 <b>'.e((string) __('notification::app.telegram.items', ['count' => $totalQty], $locale)).':</b>';

            $maxItems = 5;

            foreach ($items->take($maxItems) as $item) {
                $qty = (int) ($item->qty_ordered ?? 1);
                $name = trim((string) ($item->name ?? $item->sku ?? '#'.$item->id));
                $lines[] = '• '.e($name).' × '.$qty;
            }

            if ($items->count() > $maxItems) {
                $remaining = $items->count() - $maxItems;
                $lines[] = '• '.e((string) __('notification::app.telegram.more-items', ['count' => $remaining], $locale));
            }
        }

        if ($order->created_at) {
            $timezone = (string) config('telegram.orders.timezone', config('app.timezone', 'Asia/Kuwait'));

            try {
                $formattedTime = $order->created_at->copy()->timezone($timezone)->format('Y-m-d h:i A');
            } catch (\Throwable) {
                $formattedTime = $order->created_at->format('Y-m-d h:i A');
            }

            $lines[] = '';
            $lines[] = '🕒 <b>'.e((string) __('notification::app.telegram.time', [], $locale)).':</b> '.e($formattedTime);
        }

        $viewOrderLabel = (string) __('notification::app.telegram.view-order', [], $locale);

        $lines[] = '';
        $lines[] = '🔗 <a href="'.e($orderUrl).'">'.e($viewOrderLabel).'</a>';

        return [
            'text' => implode("\n", $lines),
            'order_url' => $orderUrl,
            'reply_markup' => $this->buildInlineUrlButton($viewOrderLabel, $orderUrl),
        ];
    }

    /**
     * Send an HTML-formatted message to all configured Telegram chat IDs.
     *
     * @param  ?array<string, mixed>  $replyMarkup
     * @return array{sent: int, failed: int}
     */
    public function sendHtmlMessage(string $text, ?array $replyMarkup = null): array
    {
        $results = [
            'sent' => 0,
            'failed' => 0,
        ];

        if (! $this->isConfigured()) {
            return $results;
        }

        $botToken = (string) config('telegram.orders.bot_token');
        $timeout = max(3, (int) config('telegram.orders.timeout', 10));
        $endpoint = "https://api.telegram.org/bot{$botToken}/sendMessage";

        foreach ($this->getChatIds() as $chatId) {
            $payload = [
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ];

            if (! empty($replyMarkup)) {
                $payload['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            try {
                $response = Http::timeout($timeout)->asForm()->post($endpoint, $payload);

                if ($response->successful() && (bool) $response->json('ok', true)) {
                    $results['sent']++;

                    continue;
                }

                $results['failed']++;

                Log::warning('TelegramOrders: Telegram API returned an error.', [
                    'chat_id' => $chatId,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
            } catch (\Throwable $e) {
                $results['failed']++;

                Log::warning('TelegramOrders: Failed to send Telegram notification.', [
                    'chat_id' => $chatId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $results;
    }

    /**
     * Resolve the configured locale for Telegram order messages.
     */
    protected function getLocale(): string
    {
        $locale = trim((string) config('telegram.orders.locale', 'ar'));

        return $locale !== '' ? $locale : (string) app()->getLocale();
    }

    /**
     * Resolve customer display name with clean fallbacks.
     */
    protected function resolveCustomerName(OrderContract $order, string $locale): string
    {
        $customerName = trim((string) $order->customer_full_name);

        if ($customerName === '') {
            $billingAddress = $order->billing_address;
            $customerName = trim((string) (($billingAddress?->first_name ?? '').' '.($billingAddress?->last_name ?? '')));
        }

        if ($customerName === '') {
            $customerName = trim((string) ($order->customer_email ?? ''));
        }

        if ($customerName === '') {
            $customerName = (string) __('notification::app.push.guest-customer', [], $locale);
        }

        return $customerName;
    }

    /**
     * Resolve customer phone number from billing or shipping address.
     */
    protected function resolveCustomerPhone(OrderContract $order): string
    {
        $phone = trim((string) ($order->billing_address?->phone ?? ''));

        if ($phone === '') {
            $phone = trim((string) ($order->shipping_address?->phone ?? ''));
        }

        return $phone;
    }

    /**
     * Format the order grand total safely.
     */
    protected function formatOrderTotal(OrderContract $order): string
    {
        $currencyCode = $order->order_currency_code ?: $order->base_currency_code;

        try {
            return (string) core()->formatPrice((float) $order->grand_total, $currencyCode);
        } catch (\Throwable) {
            return trim(number_format((float) $order->grand_total, 2).' '.($currencyCode ?? ''));
        }
    }

    /**
     * Resolve payment method title safely.
     */
    protected function resolvePaymentTitle(OrderContract $order): string
    {
        $payment = $order->payment;

        if (! $payment) {
            return '';
        }

        $title = trim((string) ($payment->method_title ?? ''));

        if ($title !== '') {
            return $title;
        }

        return trim((string) ($payment->method ?? ''));
    }

    /**
     * Build a Telegram inline keyboard button for public HTTPS URLs.
     *
     * @return ?array<string, mixed>
     */
    protected function buildInlineUrlButton(string $label, string $url): ?array
    {
        $parsed = parse_url($url);

        if (
            ! is_array($parsed)
            || ($parsed['scheme'] ?? '') !== 'https'
            || empty($parsed['host'])
            || in_array($parsed['host'], ['localhost', '127.0.0.1'], true)
        ) {
            return null;
        }

        return [
            'inline_keyboard' => [
                [
                    [
                        'text' => $label,
                        'url' => $url,
                    ],
                ],
            ],
        ];
    }
}
