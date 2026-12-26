<?php

namespace Webkul\Shop\Http\Controllers\API;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Webkul\CartRule\Repositories\CartRuleCouponRepository;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Models\CartAddress;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Product\Exceptions\InsufficientProductInventoryException;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Shipping\Facades\Shipping;
use Webkul\Shop\Http\Resources\CartResource;
use Webkul\Shop\Http\Resources\ProductResource;

class CartController extends APIController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ProductRepository $productRepository,
        protected CartRuleCouponRepository $cartRuleCouponRepository
    ) {}

    /**
     * Cart.
     */
    public function index(): JsonResource
    {
        Cart::collectTotals();

        $response = [
            'data' => ($cart = Cart::getCart()) ? new CartResource($cart) : null,
        ];

        if (session()->has('info')) {
            $response['message'] = session()->get('info');
        }

        return new JsonResource($response);
    }

    /**
     * Store items in cart.
     */
    public function store()
    {
        $this->validate(request(), [
            'product_id' => 'required|integer|exists:products,id',
            'is_buy_now' => 'integer|in:0,1',
            'quantity' => 'integer|min:1',
        ]);

        $product = $this->productRepository->with('parent')->findOrFail(request()->input('product_id'));

        try {
            if (! $product->status) {
                throw new \Exception(trans('shop::app.checkout.cart.inactive-add'));
            }

            $this->ensureUnderOneDinarThreshold($product);

            $response = [];

            if (request()->get('is_buy_now')) {
                Cart::deActivateCart();

                $response['redirect'] = route('shop.checkout.onepage.index');
            }

            $cart = Cart::addProduct($product, request()->all());

            return new JsonResource(array_merge([
                'data' => new CartResource($cart),
                'message' => trans('shop::app.checkout.cart.item-add-to-cart'),
            ], $response));
        } catch (InsufficientProductInventoryException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $exception) {
            return response()->json([
                'redirect_uri' => route('shop.product_or_category.index', $product->url_key),
                'message' => $exception->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Removes the item from the cart if it exists.
     */
    public function destroy(): JsonResource
    {
        $this->validate(request(), [
            'cart_item_id' => 'required|exists:cart_items,id',
        ]);

        Cart::removeItem(request()->input('cart_item_id'));

        Cart::collectTotals();

        return new JsonResource([
            'data' => new CartResource(Cart::getCart()),
            'message' => trans('shop::app.checkout.cart.success-remove'),
        ]);
    }

    /**
     * Method for remove selected items from cart
     */
    public function destroySelected(): JsonResource
    {
        foreach (request()->input('ids') as $id) {
            Cart::removeItem($id);
        }

        Cart::collectTotals();

        return new JsonResource([
            'data' => new CartResource(Cart::getCart()) ?? null,
            'message' => trans('shop::app.checkout.cart.index.remove-selected-success'),
        ]);
    }

    /**
     * Method for move to wishlist selected items from cart
     */
    public function moveToWishlist(): JsonResource
    {
        foreach (request()->input('ids') as $index => $id) {
            $qty = request()->input('qty')[$index];

            Cart::moveToWishlist($id, $qty);
        }

        Cart::collectTotals();

        return new JsonResource([
            'data' => new CartResource(Cart::getCart()) ?? null,
            'message' => trans('shop::app.checkout.cart.index.move-to-wishlist-success'),
        ]);
    }

    /**
     * Updates the quantity of the items present in the cart.
     */
    public function update()
    {
        try {
            Cart::updateItems(request()->input());

            Cart::collectTotals();

            return new JsonResource([
                'data' => new CartResource(Cart::getCart()),
                'message' => trans('shop::app.checkout.cart.index.quantity-update'),
            ]);
        } catch (\Exception $exception) {
            return response()->json([
                'data' => ($cart = Cart::getCart()) ? new CartResource($cart) : null,
                'message' => $exception->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Estimate Shipping and Tax amount
     */
    public function estimateShippingMethods(): JsonResource
    {
        $this->validate(request(), [
            'country' => 'required',
            'state' => 'required',
            'postcode' => 'required',
            'shipping_method' => 'sometimes|required',
        ]);

        $cart = Cart::getCart();

        $address = (new CartAddress)->fill([
            'country' => request()->input('country'),
            'state' => request()->input('state'),
            'postcode' => request()->input('postcode'),
            'cart_id' => $cart->id,
        ]);

        $cart->setRelation('billing_address', $address);

        $cart->setRelation('shipping_address', $address);

        Cart::setCart($cart);

        if (request()->has('shipping_method')) {
            Cart::saveShippingMethod(request()->input('shipping_method'));
        }

        Cart::collectTotals();

        $cartResource = (new CartResource(Cart::getCart()))->jsonSerialize();

        return new JsonResource([
            'data' => [
                'cart' => $cartResource,
                'shipping_methods' => array_values(Shipping::collectRates()['shippingMethods']),
            ],
        ]);
    }

    /**
     * Apply coupon to the cart.
     */
    public function storeCoupon()
    {
        $validatedData = $this->validate(request(), [
            'code' => 'required',
        ]);

        try {
            if (strlen($validatedData['code'])) {
                $coupon = $this->cartRuleCouponRepository->findOneByField('code', $validatedData['code']);

                if (! $coupon) {
                    return (new JsonResource([
                        'data' => new CartResource(Cart::getCart()),
                        'message' => trans('shop::app.checkout.coupon.invalid'),
                    ]))->response()->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                if ($coupon->cart_rule->status) {
                    if (Cart::getCart()->coupon_code == $coupon->code) {
                        return (new JsonResource([
                            'data' => new CartResource(Cart::getCart()),
                            'message' => trans('shop::app.checkout.coupon.already-applied'),
                        ]))->response()->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
                    }

                    Cart::setCouponCode($coupon->code)->collectTotals();

                    if (Cart::getCart()->coupon_code == $coupon->code) {
                        return new JsonResource([
                            'data' => new CartResource(Cart::getCart()),
                            'message' => trans('shop::app.checkout.coupon.success-apply'),
                        ]);
                    }
                }

                return (new JsonResource([
                    'data' => new CartResource(Cart::getCart()),
                    'message' => trans('Coupon not found.'),
                ]))->response()->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        } catch (\Exception $e) {
            return (new JsonResource([
                'data' => new CartResource(Cart::getCart()),
                'message' => trans('shop::app.checkout.coupon.error'),
            ]))->response()->setStatusCode(Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Remove applied coupon from the cart.
     */
    public function destroyCoupon(): JsonResource
    {
        Cart::removeCouponCode()->collectTotals();

        return new JsonResource([
            'data' => new CartResource(Cart::getCart()),
            'message' => trans('shop::app.checkout.coupon.remove'),
        ]);
    }

    /**
     * Cross-sell product listings.
     *
     * @return JsonResource::collection
     */
    public function crossSellProducts()
    {
        $cart = Cart::getCart();

        if (! $cart) {
            return new JsonResource([
                'data' => [],
            ]);
        }

        $productIds = $cart->items->pluck('product_id')->toArray();

        $productsQuery = $this->productRepository
            ->select('products.*', 'product_cross_sells.child_id')
            ->join('product_cross_sells', 'products.id', '=', 'product_cross_sells.child_id')
            ->whereIn('product_cross_sells.parent_id', $productIds)
            ->whereNotIn('product_cross_sells.child_id', $productIds);

        foreach (['status', 'visible_individually'] as $attributeCode) {
            $productsQuery->whereHas('attribute_values', function ($attributeQuery) use ($attributeCode) {
                $attributeQuery->whereHas('attribute', fn ($attr) => $attr->where('code', $attributeCode))
                    ->where('boolean_value', 1);
            });
        }

        $products = $productsQuery
            ->groupBy('product_cross_sells.child_id')
            ->take(core()->getConfigData('catalog.products.cart_view_page.no_of_cross_sells_products'))
            ->get();

        return ProductResource::collection($products);
    }

    /**
     * Prevent adding under-1-dinar products before cart reaches minimum qualifying subtotal.
     */
    protected function ensureUnderOneDinarThreshold($product): void
    {
        if (! config('store_features.under_one_dinar.enforce_min_cart_to_buy', false)) {
            return;
        }

        $hiddenSlug = config('store_features.under_one_dinar.slug', 'under-1-dinar');
        $minThreshold = (float) config('store_features.under_one_dinar.min_cart_subtotal', 10.0);

        $isUnderOneDinar = $product->categories->contains('slug', $hiddenSlug);

        if (! $isUnderOneDinar || $minThreshold <= 0) {
            return;
        }

        $cart = Cart::getCart();

        if (! $cart || ! $cart->items->count()) {
            throw new \Exception(trans('shop::app.checkout.cart.under-one-dinar-min-amount', [
                'amount' => core()->formatPrice($minThreshold),
            ]));
        }

        $qualifyingSubTotal = (float) $cart->items->sum(function ($item) use ($hiddenSlug) {
            $itemCategories = $item->product?->categories ?? collect();

            if ($itemCategories->contains('slug', $hiddenSlug)) {
                return 0;
            }

            return (float) $item->total;
        });

        if ($qualifyingSubTotal < $minThreshold) {
            throw new \Exception(trans('shop::app.checkout.cart.under-one-dinar-min-amount', [
                'amount' => core()->formatPrice($minThreshold),
            ]));
        }
    }

    /**
     * Store a custom mix-and-match bundle of products in cart.
     */
    public function storeBundle()
    {
        $this->validate(request(), [
            'product_ids' => 'required|array|min:2|max:5',
            'product_ids.*' => 'required|integer|exists:products,id',
            'consume_cart_items' => 'sometimes|array|max:5',
            'consume_cart_items.*.cart_item_id' => 'required_with:consume_cart_items|integer',
            'consume_cart_items.*.quantity' => 'required_with:consume_cart_items|integer|min:1|max:5',
        ]);

        $savedSessionCart = session()->get('cart');
        $savedCartId = Cart::getCart()?->id;

        try {
            $bundleId = uniqid('mix_', true);
            $underOneSlug = config('store_features.under_one_dinar.slug', 'under-1-dinar');
            $productsToAdd = [];

            foreach (request()->input('product_ids') as $productId) {
                $product = $this->productRepository->with(['parent', 'categories'])->findOrFail($productId);

                if (! $product->status) {
                    throw new \Exception(trans('shop::app.checkout.cart.inactive-add'));
                }

                if ($product->categories->contains('slug', $underOneSlug)) {
                    throw new \Exception(trans('shop::app.products.view.build-bundle.under-one-excluded'));
                }

                $this->ensureUnderOneDinarThreshold($product);

                $productsToAdd[] = $product;
            }

            $consumeEntries = request()->input('consume_cart_items', []);

            DB::transaction(function () use ($productsToAdd, $bundleId, $consumeEntries) {
                if (! empty($consumeEntries) && ($currentCart = Cart::getCart())) {
                    $currentCart->load('items');

                    foreach ($consumeEntries as $entry) {
                        $existingItem = $currentCart->items->firstWhere('id', (int) ($entry['cart_item_id'] ?? 0));

                        if (! $existingItem || ! empty($existingItem->additional['mix_bundle_id'])) {
                            continue;
                        }

                        $consumeQty = min((int) $entry['quantity'], (int) $existingItem->quantity);

                        if ($consumeQty <= 0) {
                            continue;
                        }

                        if ($consumeQty >= (int) $existingItem->quantity) {
                            $existingItem->delete();
                        } else {
                            $newQty = (int) $existingItem->quantity - $consumeQty;
                            $additional = is_array($existingItem->additional) ? $existingItem->additional : [];
                            $additional['quantity'] = $newQty;

                            $existingItem->quantity = $newQty;
                            $existingItem->total = core()->convertPrice($existingItem->base_price * $newQty);
                            $existingItem->total_incl_tax = core()->convertPrice($existingItem->base_price_incl_tax * $newQty);
                            $existingItem->base_total = $existingItem->base_price * $newQty;
                            $existingItem->base_total_incl_tax = $existingItem->base_price_incl_tax * $newQty;
                            $existingItem->total_weight = $existingItem->weight * $newQty;
                            $existingItem->base_total_weight = $existingItem->weight * $newQty;
                            $existingItem->additional = $additional;
                            $existingItem->save();
                        }
                    }

                    $currentCart->unsetRelation('items')->unsetRelation('all_items');
                }

                foreach ($productsToAdd as $product) {
                    Cart::addProduct($product, [
                        'product_id' => $product->id,
                        'quantity' => 1,
                        'mix_bundle_id' => $bundleId,
                    ]);
                }

                Cart::collectTotals();
            });

            $cart = Cart::getCart();

            return new JsonResource([
                'data' => $cart ? new CartResource($cart) : null,
                'message' => trans('shop::app.products.view.build-bundle.added-to-cart'),
            ]);
        } catch (InsufficientProductInventoryException $exception) {
            if ($savedSessionCart && ! session()->has('cart')) {
                session()->put('cart', $savedSessionCart);
            }

            if ($savedCartId && ($restoredCart = app(CartRepository::class)->find($savedCartId))) {
                Cart::setCart($restoredCart);
            }

            return response()->json([
                'message' => $exception->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $exception) {
            if ($savedSessionCart && ! session()->has('cart')) {
                session()->put('cart', $savedSessionCart);
            }

            if ($savedCartId && ($restoredCart = app(CartRepository::class)->find($savedCartId))) {
                Cart::setCart($restoredCart);
            }

            return response()->json([
                'message' => $exception->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        }
    }
}
