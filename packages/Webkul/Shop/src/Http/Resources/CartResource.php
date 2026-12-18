<?php

namespace Webkul\Shop\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Webkul\Payment\Facades\Payment;
use Webkul\Tax\Facades\Tax;

class CartResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array
     */
    public function toArray($request)
    {
        $taxes = collect(Tax::getTaxRatesWithAmount($this, true))->map(function ($rate) {
            return core()->currency($rate ?? 0);
        });

        $originalBaseSubTotal = $this->items->sum(function ($item) {
            $regularProduct = $item->child?->product ?? $item->product;
            $regularBasePrice = (float) ($regularProduct?->price ?? $item->base_price);

            return max($regularBasePrice, (float) $item->base_price) * $item->quantity;
        });

        $originalSubTotal = core()->convertPrice($originalBaseSubTotal);
        $discountedSubTotal = max(0, (float) $this->sub_total - (float) $this->discount_amount);
        $savingsAmount = max(0, $originalSubTotal - $discountedSubTotal);

        if ($savingsAmount < 0.001) {
            $savingsAmount = 0;
        }

        $freeShippingMin = core()->getConfigData('sales.carriers.free.active')
            ? (float) core()->getConfigData('sales.carriers.free.minimum_order_amount')
            : 0;
        $freeShippingThreshold = $freeShippingMin > 0 ? core()->convertPrice($freeShippingMin) : 0;
        $freeShippingRemaining = $freeShippingThreshold > 0
            ? max(0, $freeShippingThreshold - (float) $this->sub_total)
            : 0;

        return [
            'id' => $this->id,
            'is_guest' => $this->is_guest,
            'customer_id' => $this->customer_id,
            'items_count' => (int) $this->items_count,
            'items_qty' => (int) round((float) $this->items_qty),
            'applied_taxes' => $taxes,
            'tax_total' => $this->tax_total,
            'formatted_tax_total' => core()->formatPrice($this->tax_total),
            'sub_total_incl_tax' => $this->sub_total_incl_tax,
            'sub_total' => $this->sub_total,
            'formatted_sub_total_incl_tax' => core()->formatPrice($this->sub_total_incl_tax),
            'formatted_sub_total' => core()->formatPrice($this->sub_total),
            'original_sub_total' => $originalSubTotal,
            'formatted_original_sub_total' => core()->formatPrice($originalSubTotal),
            'discounted_sub_total' => $discountedSubTotal,
            'formatted_discounted_sub_total' => core()->formatPrice($discountedSubTotal),
            'savings_amount' => $savingsAmount,
            'formatted_savings_amount' => core()->formatPrice($savingsAmount),
            'free_shipping_threshold' => $freeShippingThreshold,
            'free_shipping_remaining' => $freeShippingRemaining,
            'formatted_free_shipping_remaining' => core()->formatPrice($freeShippingRemaining),
            'free_shipping_qualified' => $freeShippingThreshold > 0 && $freeShippingRemaining <= 0.001,
            'coupon_code' => $this->coupon_code,
            'discount_amount' => $this->discount_amount,
            'formatted_discount_amount' => core()->formatPrice($this->discount_amount),
            'shipping_method' => $this->shipping_method,
            'shipping_amount' => $this->shipping_amount,
            'formatted_shipping_amount' => core()->formatPrice($this->shipping_amount),
            'shipping_amount_incl_tax' => $this->shipping_amount_incl_tax,
            'formatted_shipping_amount_incl_tax' => core()->formatPrice($this->shipping_amount_incl_tax),
            'grand_total' => $this->grand_total,
            'formatted_grand_total' => core()->formatPrice($this->grand_total),
            'items' => CartItemResource::collection($this->items),
            'billing_address' => new AddressResource($this->billing_address),
            'shipping_address' => new AddressResource($this->shipping_address),
            'have_stockable_items' => $this->haveStockableItems(),
            'payment_method' => $this->payment?->method,
            'payment_method_title' => core()->getConfigData('sales.payment_methods.'.$this->payment?->method.'.title'),
            'payment_methods' => Payment::getPaymentMethods(),
        ];
    }
}
