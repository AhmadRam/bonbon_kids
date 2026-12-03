<?php

namespace Webkul\Shop\Http\Controllers\API;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\Customer\Repositories\CustomerRepository;
use Webkul\Daftra\Services\CheckoutStockVerifier;
use Webkul\Payment\Facades\Payment;
use Webkul\Product\Exceptions\InsufficientProductInventoryException;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Transformers\OrderResource;
use Webkul\Shipping\Facades\Shipping;
use Webkul\Shop\Http\Requests\CartAddressRequest;
use Webkul\Shop\Http\Resources\CartResource;

class OnepageController extends APIController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected OrderRepository $orderRepository,
        protected CustomerRepository $customerRepository
    ) {}

    /**
     * Return cart summary.
     */
    public function summary(): JsonResource
    {
        $cart = Cart::getCart();

        return new CartResource($cart);
    }

    /**
     * Store address.
     */
    public function storeAddress(CartAddressRequest $cartAddressRequest): JsonResource
    {
        $params = $cartAddressRequest->all();

        if (
            ! auth()->guard('customer')->check()
            && ! Cart::getCart()->hasGuestCheckoutItems()
        ) {
            return new JsonResource([
                'redirect' => true,
                'data' => route('shop.customer.session.index'),
            ]);
        }

        if (Cart::hasError()) {
            return new JsonResource([
                'redirect' => true,
                'redirect_url' => route('shop.checkout.cart.index'),
            ]);
        }

        Cart::saveAddresses($params);

        $cart = Cart::getCart();

        Cart::collectTotals();

        if ($cart->haveStockableItems()) {
            if (! $rates = Shipping::collectRates()) {
                return new JsonResource([
                    'redirect' => true,
                    'redirect_url' => route('shop.checkout.cart.index'),
                ]);
            }

            return new JsonResource([
                'redirect' => false,
                'data' => $rates,
            ]);
        }

        return new JsonResource([
            'redirect' => false,
            'data' => Payment::getSupportedPaymentMethods(),
        ]);
    }

    /**
     * Store shipping method.
     *
     * @return Response
     */
    public function storeShippingMethod()
    {
        $validatedData = $this->validate(request(), [
            'shipping_method' => 'required',
        ]);

        if (
            Cart::hasError()
            || ! $validatedData['shipping_method']
            || ! Cart::saveShippingMethod($validatedData['shipping_method'])
        ) {
            return response()->json([
                'redirect_url' => route('shop.checkout.cart.index'),
            ], Response::HTTP_FORBIDDEN);
        }

        Cart::collectTotals();

        return response()->json(Payment::getSupportedPaymentMethods());
    }

    /**
     * Store payment method.
     *
     * @return array
     */
    public function storePaymentMethod()
    {
        $validatedData = $this->validate(request(), [
            'payment' => 'required',
        ]);

        if (
            Cart::hasError()
            || ! $validatedData['payment']
            || ! Cart::savePaymentMethod($validatedData['payment'])
        ) {
            $errors = Cart::getErrors();

            return response()->json([
                'redirect_url' => route('shop.checkout.cart.index'),
                'message' => $errors['message'] ?? trans('shop::app.checkout.cart.inventory-warning'),
            ], Response::HTTP_FORBIDDEN);
        }

        Cart::collectTotals();

        $cart = Cart::getCart();

        return [
            'cart' => new CartResource($cart),
        ];
    }

    /**
     * Store order
     */
    public function storeOrder()
    {
        $cart = Cart::getCart();

        if (! $cart) {
            return new JsonResource([
                'redirect' => true,
                'redirect_url' => route('shop.checkout.cart.index'),
            ]);
        }

        $lock = Cache::lock('checkout_order_cart_'.$cart->id, 30);

        try {
            return $lock->block(15, function () use ($cart) {
                $existingOrder = $this->orderRepository->findOneByField('cart_id', $cart->id);

                if ($existingOrder) {
                    Cart::deActivateCart();

                    session()->flash('order_id', $existingOrder->id);

                    return new JsonResource([
                        'redirect' => true,
                        'redirect_url' => route('shop.checkout.onepage.success'),
                    ]);
                }

                $cart->refresh();

                if (! $cart->is_active) {
                    return new JsonResource([
                        'redirect' => true,
                        'redirect_url' => route('shop.checkout.cart.index'),
                    ]);
                }

                if (Cart::hasError()) {
                    $errors = Cart::getErrors();

                    session()->flash('warning', $errors['message'] ?? trans('shop::app.checkout.cart.inventory-warning'));

                    return new JsonResource([
                        'redirect' => true,
                        'redirect_url' => route('shop.checkout.cart.index'),
                    ]);
                }

                Cart::collectTotals();

                try {
                    $this->validateOrder();
                } catch (\Exception $e) {
                    return response()->json([
                        'message' => $e->getMessage(),
                    ], 500);
                }

                $cart = Cart::getCart();

                $stockVerifier = app(CheckoutStockVerifier::class);
                $stockShortages = $stockVerifier->verifyCart($cart);

                if (! empty($stockShortages)) {
                    return response()->json([
                        'message' => $stockVerifier->formatShortageMessage($stockShortages),
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                if ($redirectUrl = Payment::getRedirectUrl($cart)) {
                    return new JsonResource([
                        'redirect' => true,
                        'redirect_url' => $redirectUrl,
                    ]);
                }

                $data = (new OrderResource($cart))->jsonSerialize();

                try {
                    $order = $this->orderRepository->create($data);
                } catch (InsufficientProductInventoryException $e) {
                    return response()->json([
                        'message' => $e->getMessage(),
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                } catch (CouponUsageLimitExceededException $e) {
                    cart()->removeCouponCode();

                    Cart::collectTotals();

                    return new JsonResource([
                        'redirect' => false,
                        'message' => trans('shop::app.checkout.coupon.usage-limit-exceeded'),
                    ]);
                }

                Cart::deActivateCart();

                session()->flash('order_id', $order->id);

                return new JsonResource([
                    'redirect' => true,
                    'redirect_url' => route('shop.checkout.onepage.success'),
                ]);
            });
        } catch (LockTimeoutException $e) {
            $existingOrder = $this->orderRepository->findOneByField('cart_id', $cart->id);

            if ($existingOrder) {
                Cart::deActivateCart();

                session()->flash('order_id', $existingOrder->id);

                return new JsonResource([
                    'redirect' => true,
                    'redirect_url' => route('shop.checkout.onepage.success'),
                ]);
            }

            return response()->json([
                'message' => 'جاري معالجة طلبك بالفعل، يرجى الانتظار لحظة.',
            ], 429);
        }
    }

    /**
     * Validate order before creation.
     *
     * @return void|\Exception
     */
    public function validateOrder()
    {
        $cart = Cart::getCart();

        $minimumOrderAmount = core()->getConfigData('sales.order_settings.minimum_order.minimum_order_amount') ?: 0;

        if (
            auth()->guard('customer')->check()
            && auth()->guard('customer')->user()->is_suspended
        ) {
            throw new \Exception(trans('shop::app.checkout.cart.suspended-account-message'));
        }

        if (
            auth()->guard('customer')->user()
            && ! auth()->guard('customer')->user()->status
        ) {
            throw new \Exception(trans('shop::app.checkout.cart.inactive-account-message'));
        }

        if (! Cart::haveMinimumOrderAmount()) {
            throw new \Exception(trans('shop::app.checkout.cart.minimum-order-message', ['amount' => core()->currency($minimumOrderAmount)]));
        }

        if ($cart->haveStockableItems() && ! $cart->shipping_address) {
            throw new \Exception(trans('shop::app.checkout.onepage.address.check-shipping-address'));
        }

        if (! $cart->billing_address) {
            throw new \Exception(trans('shop::app.checkout.onepage.address.check-billing-address'));
        }

        if (
            $cart->haveStockableItems()
            && ! $cart->selected_shipping_rate
        ) {
            throw new \Exception(trans('shop::app.checkout.cart.specify-shipping-method'));
        }

        if (! $cart->payment) {
            throw new \Exception(trans('shop::app.checkout.cart.specify-payment-method'));
        }
    }
}
