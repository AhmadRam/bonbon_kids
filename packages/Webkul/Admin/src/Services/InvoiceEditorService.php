<?php

namespace Webkul\Admin\Services;

use Illuminate\Support\Facades\DB;
use Spatie\ResponseCache\Facades\ResponseCache;
use Webkul\Daftra\Listeners\OrderListener;
use Webkul\Product\Jobs\UpdateCreateInventoryIndex as UpdateCreateInventoryIndexJob;
use Webkul\Product\Models\Product;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\InvoiceItem;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderItemRepository;

class InvoiceEditorService
{
    public function __construct(
        protected OrderItemRepository $orderItemRepository
    ) {}

    /**
     * Format phone numbers for printable invoices:
     * strips Kuwait country code (+965 / 00965 / 965) when followed by 8 digits
     * and removes any leading "+" so drivers can dial directly.
     */
    public static function formatDisplayPhone(?string $phone): string
    {
        $rawPhone = trim((string) ($phone ?? ''));
        $cleanPhone = preg_replace('/[\s\-\(\)]+/', '', $rawPhone);

        if (preg_match('/^(?:\+965|00965|965)(\d{8})$/', $cleanPhone, $matches)) {
            return $matches[1];
        }

        return ltrim($cleanPhone, '+');
    }

    /**
     * Apply edits to an invoice, keep its order items/totals & local inventory synchronized,
     * record an order audit comment, and queue Daftra re-sync if requested.
     *
     * @return array{old_grand_total: float, new_grand_total: float, daftra_queued: bool}
     */
    public function updateInvoice(Invoice $invoice, array $payload, ?string $adminName = null): array
    {
        $invoice->load([
            'items.order_item.child.product',
            'items.order_item.product',
            'items.child',
            'items.product',
            'order.items.child.product',
            'order.items.product',
            'order.addresses',
            'order.invoices.items',
            'order.payment',
        ]);

        $order = $invoice->order;
        $hadDaftraInvoice = ! empty($order->daftra_invoice_id);
        $storeId = (int) config('daftra.store_id', 2);

        $oldGrandTotal = (float) $invoice->base_grand_total;
        $oldStockMap = $this->resolveStockMapForInvoice($invoice);
        $oldSkus = $this->collectSkusForInvoice($invoice);
        $oldSummaryLines = $this->summarizeItems($invoice->items);

        $affectedProductIds = [];

        DB::transaction(function () use ($invoice, $order, $payload, $hadDaftraInvoice, $storeId, $oldStockMap, $oldGrandTotal, $oldSummaryLines, $adminName, &$affectedProductIds) {
            $rate = (float) ($order->base_to_order_rate ?: 1);
            $existingItems = $invoice->items->keyBy('id');
            $retainedItemIds = [];

            foreach ($payload['items'] as $row) {
                $invoiceItemId = ! empty($row['invoice_item_id']) ? (int) $row['invoice_item_id'] : null;
                $product = Product::findOrFail((int) $row['product_id']);
                $qty = max(1, (int) $row['qty']);

                $basePrice = round(max(0, (float) $row['price']), 4);
                $price = round($basePrice * $rate, 4);

                $baseDiscount = round(max(0, (float) ($row['discount_amount'] ?? 0)), 4);
                $discount = round($baseDiscount * $rate, 4);

                $baseTax = round(max(0, (float) ($row['tax_amount'] ?? 0)), 4);
                $tax = round($baseTax * $rate, 4);

                $baseTotal = round($basePrice * $qty, 4);
                $total = round($price * $qty, 4);

                $unitBaseTax = $qty > 0 ? round($baseTax / $qty, 4) : 0.0;
                $unitTax = $qty > 0 ? round($tax / $qty, 4) : 0.0;

                if ($invoiceItemId && $existingItems->has($invoiceItemId)) {
                    /** @var InvoiceItem $existingItem */
                    $existingItem = $existingItems->get($invoiceItemId);
                    $retainedItemIds[] = $existingItem->id;

                    $orderItem = $existingItem->order_item;
                    $currentProductId = (int) ($orderItem?->child?->product_id ?: $existingItem->product_id);
                    $productChanged = $currentProductId !== (int) $product->id;

                    if ($orderItem) {
                        $otherInvoiceQty = (int) InvoiceItem::query()
                            ->where('order_item_id', $orderItem->id)
                            ->where('id', '!=', $existingItem->id)
                            ->sum('qty');

                        if ($productChanged && $otherInvoiceQty > 0) {
                            $oldQtyInThisInvoice = (int) $existingItem->qty;
                            $orderItem->qty_ordered = max($otherInvoiceQty, (int) $orderItem->qty_ordered - $oldQtyInThisInvoice);
                            $orderItem->save();
                            $this->orderItemRepository->collectTotals($orderItem);

                            $orderItem = $this->createOrderItemForProduct(
                                $order->id,
                                $product,
                                $qty,
                                $price,
                                $basePrice,
                                $unitTax,
                                $unitBaseTax,
                                $total,
                                $baseTotal,
                                $tax,
                                $baseTax,
                                $discount,
                                $baseDiscount
                            );
                        } else {
                            if ($productChanged) {
                                $existingItem->children()->delete();
                                $orderItem->children()->delete();

                                $orderItem->product_id = $product->id;
                                $orderItem->product_type = get_class($product);
                                $orderItem->type = $product->type;
                                $orderItem->sku = $product->sku;
                                $orderItem->name = $product->name;
                                $orderItem->additional = [
                                    'product_id' => $product->id,
                                    'quantity' => $qty,
                                ];

                                $existingItem->product_id = $product->id;
                                $existingItem->product_type = get_class($product);
                                $existingItem->sku = $product->sku;
                                $existingItem->name = $product->name;
                                $existingItem->additional = [
                                    'product_id' => $product->id,
                                    'quantity' => $qty,
                                ];
                            } else {
                                $additional = is_array($orderItem->additional) ? $orderItem->additional : [];
                                $additional['quantity'] = $qty;
                                $orderItem->additional = $additional;

                                $invAdditional = is_array($existingItem->additional) ? $existingItem->additional : [];
                                $invAdditional['quantity'] = $qty;
                                $existingItem->additional = $invAdditional;

                                $this->syncChildQuantities($orderItem, $existingItem, $qty);
                            }

                            $unitWeight = (float) ($product->weight ?? 0);
                            $newOrderedQty = $otherInvoiceQty > 0 ? ($otherInvoiceQty + $qty) : $qty;

                            $orderItem->weight = $unitWeight;
                            $orderItem->total_weight = round($unitWeight * $newOrderedQty, 4);
                            $orderItem->qty_ordered = $newOrderedQty;
                            $orderItem->price = $price;
                            $orderItem->base_price = $basePrice;
                            $orderItem->price_incl_tax = $price + $unitTax;
                            $orderItem->base_price_incl_tax = $basePrice + $unitBaseTax;
                            $orderItem->total = $otherInvoiceQty > 0 ? round($price * $newOrderedQty, 4) : $total;
                            $orderItem->base_total = $otherInvoiceQty > 0 ? round($basePrice * $newOrderedQty, 4) : $baseTotal;
                            $orderItem->total_incl_tax = $orderItem->total + $tax;
                            $orderItem->base_total_incl_tax = $orderItem->base_total + $baseTax;
                            $orderItem->tax_amount = $tax;
                            $orderItem->base_tax_amount = $baseTax;
                            $orderItem->discount_amount = $discount;
                            $orderItem->base_discount_amount = $baseDiscount;
                            $orderItem->save();
                        }
                    } else {
                        $orderItem = $this->createOrderItemForProduct(
                            $order->id,
                            $product,
                            $qty,
                            $price,
                            $basePrice,
                            $unitTax,
                            $unitBaseTax,
                            $total,
                            $baseTotal,
                            $tax,
                            $baseTax,
                            $discount,
                            $baseDiscount
                        );
                    }

                    $existingItem->order_item_id = $orderItem->id;
                    $existingItem->qty = $qty;
                    $existingItem->price = $price;
                    $existingItem->base_price = $basePrice;
                    $existingItem->price_incl_tax = $price + $unitTax;
                    $existingItem->base_price_incl_tax = $basePrice + $unitBaseTax;
                    $existingItem->total = $total;
                    $existingItem->base_total = $baseTotal;
                    $existingItem->total_incl_tax = $total + $tax;
                    $existingItem->base_total_incl_tax = $baseTotal + $baseTax;
                    $existingItem->tax_amount = $tax;
                    $existingItem->base_tax_amount = $baseTax;
                    $existingItem->discount_amount = $discount;
                    $existingItem->base_discount_amount = $baseDiscount;
                    $existingItem->save();

                    $this->orderItemRepository->collectTotals($orderItem);
                } else {
                    $newOrderItem = $this->createOrderItemForProduct(
                        $order->id,
                        $product,
                        $qty,
                        $price,
                        $basePrice,
                        $unitTax,
                        $unitBaseTax,
                        $total,
                        $baseTotal,
                        $tax,
                        $baseTax,
                        $discount,
                        $baseDiscount
                    );

                    $newInvoiceItem = InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'order_item_id' => $newOrderItem->id,
                        'name' => $product->name,
                        'sku' => $product->sku,
                        'qty' => $qty,
                        'price' => $price,
                        'price_incl_tax' => $price + $unitTax,
                        'base_price' => $basePrice,
                        'base_price_incl_tax' => $basePrice + $unitBaseTax,
                        'total' => $total,
                        'base_total' => $baseTotal,
                        'total_incl_tax' => $total + $tax,
                        'base_total_incl_tax' => $baseTotal + $baseTax,
                        'tax_amount' => $tax,
                        'base_tax_amount' => $baseTax,
                        'discount_amount' => $discount,
                        'base_discount_amount' => $baseDiscount,
                        'product_id' => $product->id,
                        'product_type' => get_class($product),
                        'additional' => [
                            'product_id' => $product->id,
                            'quantity' => $qty,
                        ],
                    ]);

                    $this->orderItemRepository->collectTotals($newOrderItem);
                    $retainedItemIds[] = $newInvoiceItem->id;
                }
            }

            foreach ($existingItems as $oldId => $removedInvoiceItem) {
                if (in_array((int) $oldId, $retainedItemIds, true)) {
                    continue;
                }

                $linkedOrderItem = $removedInvoiceItem->order_item;
                $removedQty = (int) $removedInvoiceItem->qty;

                $removedInvoiceItem->children()->delete();
                $removedInvoiceItem->delete();

                if ($linkedOrderItem) {
                    $remainingInvoiceQty = (int) InvoiceItem::query()
                        ->where('order_item_id', $linkedOrderItem->id)
                        ->sum('qty');

                    if (
                        $remainingInvoiceQty === 0
                        && (int) $linkedOrderItem->qty_shipped === 0
                        && (int) $linkedOrderItem->qty_refunded === 0
                    ) {
                        $linkedOrderItem->children()->delete();
                        $linkedOrderItem->delete();
                    } else {
                        $linkedOrderItem->qty_ordered = max($remainingInvoiceQty, (int) $linkedOrderItem->qty_ordered - $removedQty);
                        $linkedOrderItem->save();
                        $this->orderItemRepository->collectTotals($linkedOrderItem);
                    }
                }
            }

            if (array_key_exists('shipping_amount', $payload)) {
                $baseShipping = round(max(0, (float) $payload['shipping_amount']), 4);
                $shipping = round($baseShipping * $rate, 4);

                $invoice->shipping_amount = $shipping;
                $invoice->base_shipping_amount = $baseShipping;
                $invoice->shipping_amount_incl_tax = $shipping;
                $invoice->base_shipping_amount_incl_tax = $baseShipping;

                $order->shipping_amount = $shipping;
                $order->base_shipping_amount = $baseShipping;
                $order->shipping_amount_incl_tax = $shipping;
                $order->base_shipping_amount_incl_tax = $baseShipping;
            }

            if (isset($payload['phone']) && trim((string) $payload['phone']) !== '') {
                $cleanPhoneInput = trim((string) $payload['phone']);
                $addressToUpdate = $order->shipping_address ?? $order->billing_address;

                if ($addressToUpdate) {
                    $addressToUpdate->phone = $cleanPhoneInput;
                    $addressToUpdate->save();
                }
            }

            $this->recalculateInvoiceTotals($invoice);
            $this->recalculateOrderTotals($order);

            $invoice->load('items.order_item.child.product', 'items.order_item.product', 'items.product');
            $newStockMap = $this->resolveStockMapForInvoice($invoice);
            $affectedProductIds = $this->applyInventoryDeltas(
                $oldStockMap,
                $newStockMap,
                $hadDaftraInvoice,
                $storeId,
                (int) $order->channel_id
            );

            $newSummaryLines = $this->summarizeItems($invoice->items);
            $commentText = $this->buildAuditComment(
                'الفاتورة #'.($invoice->increment_id ?? $invoice->id),
                $adminName,
                $oldSummaryLines,
                $newSummaryLines,
                $oldGrandTotal,
                (float) $invoice->base_grand_total,
                $payload['note'] ?? null
            );

            OrderComment::create([
                'order_id' => $order->id,
                'customer_notified' => 0,
                'comment' => $commentText,
            ]);
        });

        if (! empty($affectedProductIds)) {
            UpdateCreateInventoryIndexJob::dispatchSync(array_values(array_unique($affectedProductIds)));

            if (class_exists(ResponseCache::class)) {
                ResponseCache::clear();
            }
        }

        [$daftraSynced, $daftraError] = $this->syncDaftraAfterEdit($order, $hadDaftraInvoice, $oldSkus, $payload);

        $invoice->refresh();

        return [
            'old_grand_total' => $oldGrandTotal,
            'new_grand_total' => (float) $invoice->base_grand_total,
            'daftra_queued' => $daftraSynced,
            'daftra_error' => $daftraError,
        ];
    }

    /**
     * Apply edits to an un-invoiced order, keep its items/totals & local inventory synchronized,
     * record an order audit comment, optionally sync Daftra, and optionally create an invoice.
     *
     * @return array{old_grand_total: float, new_grand_total: float, daftra_queued: bool, daftra_error: ?string, created_invoice_id: ?int}
     */
    public function updateOrder(Order $order, array $payload, ?string $adminName = null): array
    {
        $order->load([
            'items.child.product',
            'items.product',
            'addresses',
            'invoices',
            'payment',
        ]);

        $hadDaftraInvoice = ! empty($order->daftra_invoice_id);
        $storeId = (int) config('daftra.store_id', 2);

        $oldGrandTotal = (float) $order->base_grand_total;
        $oldStockMap = $this->resolveStockMapForOrder($order);
        $oldSkus = $this->collectSkusForOrder($order);
        $oldSummaryLines = $this->summarizeItems($order->items);

        $affectedProductIds = [];

        DB::transaction(function () use ($order, $payload, $hadDaftraInvoice, $storeId, $oldStockMap, $oldGrandTotal, $oldSummaryLines, $adminName, &$affectedProductIds) {
            $rate = (float) ($order->base_to_order_rate ?: 1);
            $existingItems = $order->items->keyBy('id');
            $retainedItemIds = [];

            foreach ($payload['items'] as $row) {
                $orderItemId = ! empty($row['order_item_id']) ? (int) $row['order_item_id'] : null;
                $product = Product::findOrFail((int) $row['product_id']);
                $qty = max(1, (int) $row['qty']);

                $basePrice = round(max(0, (float) $row['price']), 4);
                $price = round($basePrice * $rate, 4);

                $baseDiscount = round(max(0, (float) ($row['discount_amount'] ?? 0)), 4);
                $discount = round($baseDiscount * $rate, 4);

                $baseTax = round(max(0, (float) ($row['tax_amount'] ?? 0)), 4);
                $tax = round($baseTax * $rate, 4);

                $baseTotal = round($basePrice * $qty, 4);
                $total = round($price * $qty, 4);

                $unitBaseTax = $qty > 0 ? round($baseTax / $qty, 4) : 0.0;
                $unitTax = $qty > 0 ? round($tax / $qty, 4) : 0.0;

                if ($orderItemId && $existingItems->has($orderItemId)) {
                    /** @var OrderItem $orderItem */
                    $orderItem = $existingItems->get($orderItemId);
                    $retainedItemIds[] = $orderItem->id;

                    $currentProductId = (int) ($orderItem->child?->product_id ?: $orderItem->product_id);
                    $productChanged = $currentProductId !== (int) $product->id;

                    if ($productChanged) {
                        $orderItem->children()->delete();

                        $orderItem->product_id = $product->id;
                        $orderItem->product_type = get_class($product);
                        $orderItem->type = $product->type;
                        $orderItem->sku = $product->sku;
                        $orderItem->name = $product->name;
                        $orderItem->additional = [
                            'product_id' => $product->id,
                            'quantity' => $qty,
                        ];
                    } else {
                        $additional = is_array($orderItem->additional) ? $orderItem->additional : [];
                        $additional['quantity'] = $qty;
                        $orderItem->additional = $additional;

                        $this->syncOrderItemChildQuantities($orderItem, $qty);
                    }

                    $unitWeight = (float) ($product->weight ?? 0);

                    $orderItem->weight = $unitWeight;
                    $orderItem->total_weight = round($unitWeight * $qty, 4);
                    $orderItem->qty_ordered = $qty;
                    $orderItem->price = $price;
                    $orderItem->base_price = $basePrice;
                    $orderItem->price_incl_tax = $price + $unitTax;
                    $orderItem->base_price_incl_tax = $basePrice + $unitBaseTax;
                    $orderItem->total = $total;
                    $orderItem->base_total = $baseTotal;
                    $orderItem->total_incl_tax = $total + $tax;
                    $orderItem->base_total_incl_tax = $baseTotal + $baseTax;
                    $orderItem->tax_amount = $tax;
                    $orderItem->base_tax_amount = $baseTax;
                    $orderItem->discount_amount = $discount;
                    $orderItem->base_discount_amount = $baseDiscount;
                    $orderItem->save();

                    $this->orderItemRepository->collectTotals($orderItem);
                } else {
                    $newOrderItem = $this->createOrderItemForProduct(
                        $order->id,
                        $product,
                        $qty,
                        $price,
                        $basePrice,
                        $unitTax,
                        $unitBaseTax,
                        $total,
                        $baseTotal,
                        $tax,
                        $baseTax,
                        $discount,
                        $baseDiscount,
                        false
                    );

                    $this->orderItemRepository->collectTotals($newOrderItem);
                    $retainedItemIds[] = $newOrderItem->id;
                }
            }

            foreach ($existingItems as $oldId => $removedOrderItem) {
                if (in_array((int) $oldId, $retainedItemIds, true)) {
                    continue;
                }

                if (
                    (int) $removedOrderItem->qty_invoiced === 0
                    && (int) $removedOrderItem->qty_shipped === 0
                    && (int) $removedOrderItem->qty_refunded === 0
                ) {
                    $removedOrderItem->children()->delete();
                    $removedOrderItem->delete();
                }
            }

            if (array_key_exists('shipping_amount', $payload)) {
                $baseShipping = round(max(0, (float) $payload['shipping_amount']), 4);
                $shipping = round($baseShipping * $rate, 4);

                $order->shipping_amount = $shipping;
                $order->base_shipping_amount = $baseShipping;
                $order->shipping_amount_incl_tax = $shipping;
                $order->base_shipping_amount_incl_tax = $baseShipping;
            }

            if (isset($payload['phone']) && trim((string) $payload['phone']) !== '') {
                $cleanPhoneInput = trim((string) $payload['phone']);
                $addressToUpdate = $order->shipping_address ?? $order->billing_address;

                if ($addressToUpdate) {
                    $addressToUpdate->phone = $cleanPhoneInput;
                    $addressToUpdate->save();
                }
            }

            $this->recalculateOrderTotals($order);

            $order->load('items.child.product', 'items.product');
            $newStockMap = $this->resolveStockMapForOrder($order);
            $affectedProductIds = $this->applyInventoryDeltas(
                $oldStockMap,
                $newStockMap,
                $hadDaftraInvoice,
                $storeId,
                (int) $order->channel_id
            );

            $newSummaryLines = $this->summarizeItems($order->items);
            $commentText = $this->buildAuditComment(
                "الطلب #{$order->increment_id}",
                $adminName,
                $oldSummaryLines,
                $newSummaryLines,
                $oldGrandTotal,
                (float) $order->base_grand_total,
                $payload['note'] ?? null
            );

            OrderComment::create([
                'order_id' => $order->id,
                'customer_notified' => 0,
                'comment' => $commentText,
            ]);
        });

        if (! empty($affectedProductIds)) {
            UpdateCreateInventoryIndexJob::dispatchSync(array_values(array_unique($affectedProductIds)));

            if (class_exists(ResponseCache::class)) {
                ResponseCache::clear();
            }
        }

        $createdInvoiceId = null;

        if (! empty($payload['create_invoice'])) {
            $order->refresh()->load('items');
            $invoiceItems = [];

            foreach ($order->items as $orderItem) {
                if ($orderItem->qty_to_invoice > 0) {
                    $invoiceItems[$orderItem->id] = $orderItem->qty_to_invoice;
                }
            }

            if (! empty($invoiceItems)) {
                $createdInvoice = app(InvoiceRepository::class)->create([
                    'order_id' => $order->id,
                    'invoice' => ['items' => $invoiceItems],
                ]);

                $createdInvoiceId = $createdInvoice->id ?? null;
            }
        }

        [$daftraSynced, $daftraError] = $this->syncDaftraAfterEdit($order, $hadDaftraInvoice, $oldSkus, $payload);

        $order->refresh();

        return [
            'old_grand_total' => $oldGrandTotal,
            'new_grand_total' => (float) $order->base_grand_total,
            'daftra_queued' => $daftraSynced,
            'daftra_error' => $daftraError,
            'created_invoice_id' => $createdInvoiceId,
        ];
    }

    /**
     * Sync or re-sync the edited order with Daftra when requested.
     *
     * @return array{0: bool, 1: ?string}
     */
    protected function syncDaftraAfterEdit(Order $order, bool $hadDaftraInvoice, array $oldSkus, array $payload): array
    {
        $daftraSynced = false;
        $daftraError = null;

        if (
            ! empty($payload['sync_daftra'])
            && (! empty(config('daftra.api_key')) || ! empty(config('daftra.client_secret')))
        ) {
            try {
                $order->refresh();

                if ($hadDaftraInvoice) {
                    app(OrderListener::class)->resyncOrderToDaftra($order, $oldSkus, true, true);
                } else {
                    app(OrderListener::class)->syncOrderToDaftra($order, true);
                }

                $order->refresh();
                $daftraSynced = ! empty($order->daftra_invoice_id);
            } catch (\Throwable $e) {
                $daftraError = OrderListener::formatDaftraError($e);
            }
        }

        return [$daftraSynced, $daftraError];
    }

    /**
     * Create a new top-level order item for a swapped/added product.
     */
    protected function createOrderItemForProduct(
        int $orderId,
        Product $product,
        int $qty,
        float $price,
        float $basePrice,
        float $unitTax,
        float $unitBaseTax,
        float $total,
        float $baseTotal,
        float $tax,
        float $baseTax,
        float $discount,
        float $baseDiscount,
        bool $isInvoiced = true
    ): OrderItem {
        $unitWeight = (float) ($product->weight ?? 0);

        return OrderItem::create([
            'order_id' => $orderId,
            'product_id' => $product->id,
            'product_type' => get_class($product),
            'type' => $product->type,
            'sku' => $product->sku,
            'name' => $product->name,
            'weight' => $unitWeight,
            'total_weight' => round($unitWeight * $qty, 4),
            'qty_ordered' => $qty,
            'qty_invoiced' => $isInvoiced ? $qty : 0,
            'price' => $price,
            'price_incl_tax' => $price + $unitTax,
            'base_price' => $basePrice,
            'base_price_incl_tax' => $basePrice + $unitBaseTax,
            'total' => $total,
            'base_total' => $baseTotal,
            'total_incl_tax' => $total + $tax,
            'base_total_incl_tax' => $baseTotal + $baseTax,
            'total_invoiced' => $isInvoiced ? $total : 0,
            'base_total_invoiced' => $isInvoiced ? $baseTotal : 0,
            'tax_amount' => $tax,
            'base_tax_amount' => $baseTax,
            'discount_amount' => $discount,
            'base_discount_amount' => $baseDiscount,
            'additional' => [
                'product_id' => $product->id,
                'quantity' => $qty,
            ],
        ]);
    }

    /**
     * Keep child configurable order items' quantities aligned when an unchanged configurable item's qty changes.
     */
    protected function syncOrderItemChildQuantities(OrderItem $orderItem, int $newQty): void
    {
        foreach ($orderItem->children as $childOrderItem) {
            $childOrderItem->qty_ordered = $newQty;
            $childOrderItem->save();
        }
    }

    /**
     * Keep child configurable items' quantities aligned when an unchanged configurable item's qty changes.
     */
    protected function syncChildQuantities(OrderItem $orderItem, InvoiceItem $invoiceItem, int $newQty): void
    {
        $this->syncOrderItemChildQuantities($orderItem, $newQty);

        foreach ($invoiceItem->children as $childInvoiceItem) {
            $childInvoiceItem->qty = $newQty;
            $childInvoiceItem->save();
        }
    }

    /**
     * Recalculate invoice totals directly without zeroing out existing shipping.
     */
    protected function recalculateInvoiceTotals(Invoice $invoice): void
    {
        $invoice->load('items');

        $totalQty = 0;
        $subTotal = $baseSubTotal = 0.0;
        $subTotalInclTax = $baseSubTotalInclTax = 0.0;
        $taxAmount = $baseTaxAmount = 0.0;
        $discountAmount = $baseDiscountAmount = 0.0;

        foreach ($invoice->items as $item) {
            $totalQty += (int) $item->qty;
            $subTotal += (float) $item->total;
            $baseSubTotal += (float) $item->base_total;
            $subTotalInclTax += (float) $item->total_incl_tax;
            $baseSubTotalInclTax += (float) $item->base_total_incl_tax;
            $taxAmount += (float) $item->tax_amount;
            $baseTaxAmount += (float) $item->base_tax_amount;
            $discountAmount += (float) $item->discount_amount;
            $baseDiscountAmount += (float) $item->base_discount_amount;
        }

        $invoice->total_qty = $totalQty;
        $invoice->sub_total = round($subTotal, 4);
        $invoice->base_sub_total = round($baseSubTotal, 4);
        $invoice->sub_total_incl_tax = round($subTotalInclTax, 4);
        $invoice->base_sub_total_incl_tax = round($baseSubTotalInclTax, 4);
        $invoice->tax_amount = round($taxAmount + (float) $invoice->shipping_tax_amount, 4);
        $invoice->base_tax_amount = round($baseTaxAmount + (float) $invoice->base_shipping_tax_amount, 4);
        $invoice->discount_amount = round($discountAmount, 4);
        $invoice->base_discount_amount = round($baseDiscountAmount, 4);
        $invoice->grand_total = round(
            $invoice->sub_total + $invoice->tax_amount + (float) $invoice->shipping_amount - $invoice->discount_amount,
            4
        );
        $invoice->base_grand_total = round(
            $invoice->base_sub_total + $invoice->base_tax_amount + (float) $invoice->base_shipping_amount - $invoice->base_discount_amount,
            4
        );
        $invoice->save();
    }

    /**
     * Recalculate parent order totals and invoiced totals across all its items and invoices.
     */
    protected function recalculateOrderTotals($order): void
    {
        $order->load('items', 'invoices');

        $totalQtyOrdered = 0;
        $subTotal = $baseSubTotal = 0.0;
        $subTotalInclTax = $baseSubTotalInclTax = 0.0;
        $taxAmount = $baseTaxAmount = 0.0;
        $discountAmount = $baseDiscountAmount = 0.0;

        foreach ($order->items as $item) {
            $totalQtyOrdered += (int) $item->qty_ordered;
            $subTotal += (float) $item->total;
            $baseSubTotal += (float) $item->base_total;
            $subTotalInclTax += (float) $item->total_incl_tax;
            $baseSubTotalInclTax += (float) $item->base_total_incl_tax;
            $taxAmount += (float) $item->tax_amount;
            $baseTaxAmount += (float) $item->base_tax_amount;
            $discountAmount += (float) $item->discount_amount;
            $baseDiscountAmount += (float) $item->base_discount_amount;
        }

        $order->total_item_count = $order->items->count();
        $order->total_qty_ordered = $totalQtyOrdered;
        $order->sub_total = round($subTotal, 4);
        $order->base_sub_total = round($baseSubTotal, 4);
        $order->sub_total_incl_tax = round($subTotalInclTax, 4);
        $order->base_sub_total_incl_tax = round($baseSubTotalInclTax, 4);
        $order->tax_amount = round($taxAmount + (float) $order->shipping_tax_amount, 4);
        $order->base_tax_amount = round($baseTaxAmount + (float) $order->base_shipping_tax_amount, 4);
        $order->discount_amount = round($discountAmount + (float) $order->shipping_discount_amount, 4);
        $order->base_discount_amount = round($baseDiscountAmount + (float) $order->base_shipping_discount_amount, 4);
        $order->grand_total = round(
            $order->sub_total + $order->tax_amount + (float) $order->shipping_amount - $order->discount_amount,
            4
        );
        $order->base_grand_total = round(
            $order->base_sub_total + $order->base_tax_amount + (float) $order->base_shipping_amount - $order->base_discount_amount,
            4
        );

        $subTotalInvoiced = $baseSubTotalInvoiced = 0.0;
        $shippingInvoiced = $baseShippingInvoiced = 0.0;
        $taxInvoiced = $baseTaxInvoiced = 0.0;
        $discountInvoiced = $baseDiscountInvoiced = 0.0;

        foreach ($order->invoices as $inv) {
            $subTotalInvoiced += (float) $inv->sub_total;
            $baseSubTotalInvoiced += (float) $inv->base_sub_total;
            $shippingInvoiced += (float) $inv->shipping_amount;
            $baseShippingInvoiced += (float) $inv->base_shipping_amount;
            $taxInvoiced += (float) $inv->tax_amount;
            $baseTaxInvoiced += (float) $inv->base_tax_amount;
            $discountInvoiced += (float) $inv->discount_amount;
            $baseDiscountInvoiced += (float) $inv->base_discount_amount;
        }

        $order->sub_total_invoiced = round($subTotalInvoiced, 4);
        $order->base_sub_total_invoiced = round($baseSubTotalInvoiced, 4);
        $order->shipping_invoiced = round($shippingInvoiced, 4);
        $order->base_shipping_invoiced = round($baseShippingInvoiced, 4);
        $order->tax_amount_invoiced = round($taxInvoiced, 4);
        $order->base_tax_amount_invoiced = round($baseTaxInvoiced, 4);
        $order->discount_invoiced = round($discountInvoiced, 4);
        $order->base_discount_invoiced = round($baseDiscountInvoiced, 4);
        $order->grand_total_invoiced = round($subTotalInvoiced + $shippingInvoiced + $taxInvoiced - $discountInvoiced, 4);
        $order->base_grand_total_invoiced = round($baseSubTotalInvoiced + $baseShippingInvoiced + $baseTaxInvoiced - $baseDiscountInvoiced, 4);

        $order->save();
    }

    /**
     * Resolve stockable product ID => total quantity map for an invoice.
     */
    protected function resolveStockMapForInvoice(Invoice $invoice): array
    {
        $map = [];

        foreach ($invoice->items as $invoiceItem) {
            $orderItem = $invoiceItem->order_item;

            if ($orderItem && $orderItem->type === 'configurable' && $orderItem->child?->product) {
                $product = $orderItem->child->product;
            } else {
                $product = $invoiceItem->product ?? $orderItem?->product;
            }

            if (! $product || ! $product->isStockable() || ! $product->manage_stock) {
                continue;
            }

            $productId = (int) $product->id;
            $map[$productId] = ($map[$productId] ?? 0) + (int) $invoiceItem->qty;
        }

        return $map;
    }

    /**
     * Adjust local inventory (Sharq Store if Daftra-synced, otherwise ordered reservation)
     * by exact per-product quantity deltas.
     */
    protected function applyInventoryDeltas(
        array $oldStockMap,
        array $newStockMap,
        bool $hadDaftraInvoice,
        int $storeId,
        int $channelId
    ): array {
        $allProductIds = array_values(array_unique(array_merge(array_keys($oldStockMap), array_keys($newStockMap))));
        $affectedProductIds = [];
        $hasStoreSource = $hadDaftraInvoice && DB::table('inventory_sources')->where('id', $storeId)->exists();

        foreach ($allProductIds as $productId) {
            $delta = ($newStockMap[$productId] ?? 0) - ($oldStockMap[$productId] ?? 0);

            if ($delta === 0) {
                continue;
            }

            $product = Product::find($productId);

            if (! $product || ! $product->isStockable() || ! $product->manage_stock) {
                continue;
            }

            if ($hasStoreSource) {
                $sourceInventory = DB::table('product_inventories')
                    ->where('product_id', $productId)
                    ->where('inventory_source_id', $storeId)
                    ->where('vendor_id', 0)
                    ->first();

                if ($sourceInventory) {
                    DB::table('product_inventories')
                        ->where('id', $sourceInventory->id)
                        ->update(['qty' => max(0, (int) $sourceInventory->qty - $delta)]);
                } elseif ($delta < 0) {
                    DB::table('product_inventories')->insert([
                        'product_id' => $productId,
                        'inventory_source_id' => $storeId,
                        'vendor_id' => 0,
                        'qty' => abs($delta),
                    ]);
                }
            } elseif ($channelId > 0) {
                $orderedInventory = DB::table('product_ordered_inventories')
                    ->where('product_id', $productId)
                    ->where('channel_id', $channelId)
                    ->first();

                if ($orderedInventory) {
                    DB::table('product_ordered_inventories')
                        ->where('id', $orderedInventory->id)
                        ->update(['qty' => max(0, (int) $orderedInventory->qty + $delta)]);
                } elseif ($delta > 0) {
                    DB::table('product_ordered_inventories')->insert([
                        'product_id' => $productId,
                        'channel_id' => $channelId,
                        'qty' => $delta,
                    ]);
                }
            }

            $affectedProductIds[] = $productId;
        }

        return $affectedProductIds;
    }

    /**
     * Collect all SKUs currently represented on the invoice.
     */
    protected function collectSkusForInvoice(Invoice $invoice): array
    {
        $skus = [];

        foreach ($invoice->items as $item) {
            $sku = trim((string) ($item->order_item?->child?->sku ?: $item->sku));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        return array_values(array_unique($skus));
    }

    /**
     * Resolve stockable product ID => total quantity map for an order.
     */
    protected function resolveStockMapForOrder(Order $order): array
    {
        $map = [];

        foreach ($order->items as $orderItem) {
            $product = ($orderItem->type === 'configurable' && $orderItem->child?->product)
                ? $orderItem->child->product
                : $orderItem->product;

            if (! $product || ! $product->isStockable() || ! $product->manage_stock) {
                continue;
            }

            $productId = (int) $product->id;
            $map[$productId] = ($map[$productId] ?? 0) + (int) $orderItem->qty_ordered;
        }

        return $map;
    }

    /**
     * Collect all SKUs currently represented on the order.
     */
    protected function collectSkusForOrder(Order $order): array
    {
        $skus = [];

        foreach ($order->items as $item) {
            $sku = trim((string) ($item->child?->sku ?: $item->sku));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        return array_values(array_unique($skus));
    }

    /**
     * Format a concise summary of order or invoice items for the order comment log.
     */
    protected function summarizeItems($items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $sku = $item instanceof OrderItem
                ? ($item->child?->sku ?: $item->sku)
                : ($item->order_item?->child?->sku ?: $item->sku);
            $qty = $item instanceof OrderItem ? (int) $item->qty_ordered : (int) $item->qty;
            $lines[] = "{$item->name} ({$sku}) x {$qty}";
        }

        return $lines;
    }

    /**
     * Build the audit comment stored on the order history.
     */
    protected function buildAuditComment(
        string $targetLabel,
        ?string $adminName,
        array $oldItems,
        array $newItems,
        float $oldTotal,
        float $newTotal,
        ?string $note
    ): string {
        $actor = $adminName ?: 'Admin';
        $diff = round($newTotal - $oldTotal, 3);
        $diffLabel = ($diff >= 0 ? '+' : '').number_format($diff, 3);

        $parts = [
            "تم تعديل {$targetLabel} بواسطة {$actor}",
            'قبل التعديل: '.implode('، ', $oldItems),
            'بعد التعديل: '.implode('، ', $newItems),
            'الإجمالي: '.core()->formatBasePrice($oldTotal).' ← '.core()->formatBasePrice($newTotal)." ({$diffLabel})",
        ];

        if (! empty(trim((string) $note))) {
            $parts[] = 'ملاحظة: '.trim((string) $note);
        }

        return implode("\n", $parts);
    }
}
