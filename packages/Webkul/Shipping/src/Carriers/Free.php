<?php

namespace Webkul\Shipping\Carriers;

use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\CartShippingRate;

class Free extends AbstractShipping
{
    /**
     * Shipping method carrier code.
     *
     * @var string
     */
    protected $code = 'free';

    /**
     * Shipping method code.
     *
     * @var string
     */
    protected $method = 'free_free';

    /**
     * Checks if free shipping is available for the current cart.
     *
     * @return bool
     */
    public function isAvailable()
    {
        if (! $this->getConfigData('active')) {
            return false;
        }

        $minimumOrderAmount = (float) $this->getConfigData('minimum_order_amount');

        if ($minimumOrderAmount > 0) {
            $cart = Cart::getCart();

            if (! $cart) {
                return false;
            }

            $cartBaseSubTotal = (float) $cart->items->sum('base_total');

            if ($cartBaseSubTotal < $minimumOrderAmount) {
                return false;
            }
        }

        return true;
    }

    /**
     * Calculate rate for free shipping.
     *
     * @return CartShippingRate|false
     */
    public function calculate()
    {
        if (! $this->isAvailable()) {
            return false;
        }

        return $this->getRate();
    }

    /**
     * Get rate.
     */
    public function getRate(): CartShippingRate
    {
        $cartShippingRate = new CartShippingRate;

        $cartShippingRate->carrier = $this->getCode();
        $cartShippingRate->carrier_title = $this->getConfigData('title');
        $cartShippingRate->method = $this->getMethod();
        $cartShippingRate->method_title = $this->getConfigData('title');
        $cartShippingRate->method_description = $this->getConfigData('description');
        $cartShippingRate->price = 0;
        $cartShippingRate->base_price = 0;

        return $cartShippingRate;
    }
}
