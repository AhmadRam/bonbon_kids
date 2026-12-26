<?php

namespace Webkul\Shop\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class CartItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request
     * @return array
     */
    public function toArray($request)
    {
        $regularProduct = $this->child?->product ?? $this->product;
        $regularBasePrice = (float) ($regularProduct?->price ?? $this->base_price);
        $effectiveBasePrice = max($regularBasePrice, (float) $this->base_price);
        $originalPrice = core()->convertPrice($effectiveBasePrice);
        $originalTotal = core()->convertPrice($effectiveBasePrice * $this->quantity);
        $hasDiscount = ($originalPrice - (float) $this->price) > 0.001;

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'mix_bundle_id' => $this->resource->additional['mix_bundle_id'] ?? null,
            'is_under_one_dinar' => (bool) $this->product?->categories?->contains(
                'slug',
                config('store_features.under_one_dinar.slug', 'under-1-dinar')
            ),
            'quantity' => $this->quantity,
            'type' => $this->type,
            'name' => $this->name,
            'price' => $this->price,
            'formatted_price' => core()->formatPrice($this->price),
            'original_price' => $originalPrice,
            'formatted_original_price' => core()->formatPrice($originalPrice),
            'has_discount' => $hasDiscount,
            'price_incl_tax' => $this->price_incl_tax,
            'formatted_price_incl_tax' => core()->formatPrice($this->price_incl_tax),
            'total' => $this->total,
            'formatted_total' => core()->formatPrice($this->total),
            'original_total' => $originalTotal,
            'formatted_original_total' => core()->formatPrice($originalTotal),
            'total_incl_tax' => $this->total_incl_tax,
            'formatted_total_incl_tax' => core()->formatPrice($this->total_incl_tax),
            'discount_amount' => $this->discount_amount,
            'formatted_discount_amount' => core()->formatPrice($this->discount_amount),
            'base_image' => $this->getTypeInstance()->getBaseImage($this),
            'product_url_key' => $this->product->url_key,
            'options' => $this->formatAdditionalAttributes(),
            'can_change_qty' => $this->product ? $this->product->getTypeInstance()->showQuantityBox() : false,
        ];
    }

    /**
     * Format the additional attributes.
     */
    public function formatAdditionalAttributes(): array
    {
        $attributes = $this->resource->additional['attributes'] ?? [];

        if (! empty($attributes)) {
            return collect($attributes)
                ->map(function ($attribute) {
                    if (
                        isset($attribute['attribute_type'])
                        && $attribute['attribute_type'] == 'file'
                    ) {
                        $attribute['file_name'] = File::basename($attribute['option_label']);

                        $attribute['file_url'] = Storage::url($attribute['option_label']);
                    }

                    return $attribute;
                })
                ->values()
                ->toArray();
        }

        return [];
    }
}
