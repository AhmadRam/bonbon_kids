<?php

namespace Webkul\Sales\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\Sales\Contracts\Order;

class RefundItemRepository extends Repository
{
    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return 'Webkul\Sales\Contracts\RefundItem';
    }

    /**
     * Returns qty to product inventory after order refund
     *
     * @param  Order  $orderItem
     * @param  int  $quantity
     * @param  int|null  $inventorySourceId
     * @return void
     */
    public function returnQtyToProductInventory($orderItem, $quantity, $inventorySourceId = null)
    {
        if (! $product = $orderItem->product) {
            return;
        }

        if (! $product->manage_stock || $quantity <= 0) {
            return;
        }

        $isSyncedToDaftra = ! empty($orderItem->order?->daftra_invoice_id);

        if ($isSyncedToDaftra && $orderItem->getTypeInstance()->isStockable()) {
            $targetSourceId = $inventorySourceId ?: (int) config('daftra.store_id', 2);

            $this->incrementProductSourceInventory($product, (int) $targetSourceId, $quantity);

            return;
        }

        if (
            $orderItem->qty_shipped
            && $quantity > $orderItem->qty_ordered - $orderItem->qty_shipped
        ) {
            $nonShippedQty = $orderItem->qty_ordered - $orderItem->qty_shipped;

            if (($totalShippedQtyToRefund = $quantity - $nonShippedQty) > 0) {
                $shipmentItems = $orderItem->parent ? $orderItem->parent->shipment_items : $orderItem->shipment_items;

                foreach ($shipmentItems as $shipmentItem) {
                    if (! $totalShippedQtyToRefund) {
                        break;
                    }

                    $targetInventorySourceId = $inventorySourceId ?: $shipmentItem->shipment->inventory_source_id;

                    if (! $targetInventorySourceId) {
                        continue;
                    }

                    if ($orderItem->parent) {
                        $shippedQty = $orderItem->qty_ordered
                            ? ($orderItem->qty_ordered / $orderItem->parent->qty_ordered) * $shipmentItem->qty
                            : $orderItem->parent->qty_ordered;
                    } else {
                        $shippedQty = $shipmentItem->qty;
                    }

                    $shippedQtyToRefund = $totalShippedQtyToRefund > $shippedQty ? $shippedQty : $totalShippedQtyToRefund;

                    $totalShippedQtyToRefund = $totalShippedQtyToRefund > $shippedQty ? $totalShippedQtyToRefund - $shippedQty : 0;

                    $this->incrementProductSourceInventory($product, (int) $targetInventorySourceId, $shippedQtyToRefund);
                }

                $quantity -= $totalShippedQtyToRefund;
            }
        } elseif (
            ! $orderItem->getTypeInstance()->isStockable()
            && $orderItem->getTypeInstance()->showQuantityBox()
        ) {
            if ($inventorySourceId) {
                $this->incrementProductSourceInventory($product, (int) $inventorySourceId, $quantity);
            } else {
                $inventory = $orderItem->product->inventories()
                    ->whereIn('inventory_source_id', $orderItem->order->channel->inventory_sources()->pluck('id'))
                    ->orderBy('qty', 'desc')
                    ->first();

                if ($inventory) {
                    $inventory->update(['qty' => $inventory->qty + $quantity]);
                }
            }
        }

        if ($quantity > 0) {
            $orderedInventory = $product->ordered_inventories()
                ->where('channel_id', $orderItem->order->channel->id)
                ->first();

            if (! $orderedInventory) {
                return;
            }

            if (($qty = $orderedInventory->qty - $quantity) < 0) {
                $qty = 0;
            }

            $orderedInventory->update(['qty' => $qty]);
        }
    }

    /**
     * Increment or create the product_inventories record for a specific warehouse.
     */
    protected function incrementProductSourceInventory($product, int $inventorySourceId, $qty): void
    {
        if ($inventorySourceId <= 0 || $qty <= 0) {
            return;
        }

        $inventory = $product->inventories()
            ->where('inventory_source_id', $inventorySourceId)
            ->where('vendor_id', 0)
            ->first();

        if ($inventory) {
            $inventory->update(['qty' => $inventory->qty + $qty]);
        } else {
            $product->inventories()->create([
                'inventory_source_id' => $inventorySourceId,
                'vendor_id' => 0,
                'qty' => $qty,
            ]);
        }
    }
}
