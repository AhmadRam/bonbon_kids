@push('styles')
    <style>
        html,
        body {
            overflow-x: clip;
            max-width: 100%;
        }
    </style>
@endpush

<!-- SEO Meta Content -->
@push('meta')
    <meta name="description" content="@lang('shop::app.checkout.onepage.index.checkout')"/>

    <meta name="keywords" content="@lang('shop::app.checkout.onepage.index.checkout')"/>
@endPush

<x-shop::layouts
    :has-header="false"
    :has-feature="false"
    :has-footer="false"
>
    <!-- Page Title -->
    <x-slot:title>
        @lang('shop::app.checkout.onepage.index.checkout')
    </x-slot>

    {!! view_render_event('bagisto.shop.checkout.onepage.header.before') !!}

    <!-- Page Header -->
    <div class="overflow-x-hidden border-b border-zinc-200 bg-white px-4">
        <div class="mx-auto flex w-full max-w-[720px] items-center justify-between py-3.5">
            <a
                href="{{ route('shop.home.index') }}"
                class="flex min-h-[30px] items-center"
                aria-label="{{ config('app.name') }}"
            >
                <img
                    src="{{ core()->getCurrentChannel()->logo_url ?? bagisto_asset('images/logo.svg') }}"
                    alt="{{ config('app.name') }}"
                    width="131"
                    height="29"
                >
            </a>

            @guest('customer')
                @include('shop::checkout.login')
            @endguest
        </div>
    </div>

    {!! view_render_event('bagisto.shop.checkout.onepage.header.after') !!}

    <!-- Page Content -->
    <div class="mx-auto w-full max-w-[720px] overflow-x-hidden px-4 pt-5 max-md:pt-4">

        {!! view_render_event('bagisto.shop.checkout.onepage.breadcrumbs.before') !!}

        <!-- Breadcrumbs -->
        @if ((core()->getConfigData('general.general.breadcrumbs.shop')))
            <nav
                aria-label="Breadcrumb"
                class="mb-4"
            >
                <ol class="flex flex-wrap items-center gap-2 text-sm max-sm:text-xs">
                    <li class="flex items-center gap-2 font-medium text-navyBlue">
                        <a
                            href="{{ route('shop.home.index') }}"
                            class="hover:underline"
                        >
                            @lang('shop::app.checkout.onepage.index.home')
                        </a>
                        <span class="icon-arrow-right rtl:icon-arrow-left text-base text-zinc-400"></span>
                    </li>
                    <li class="flex items-center gap-2 font-medium text-navyBlue">
                        <a
                            href="{{ route('shop.checkout.cart.index') }}"
                            class="hover:underline"
                        >
                            @lang('shop::app.checkout.cart.index.cart')
                        </a>
                        <span class="icon-arrow-right rtl:icon-arrow-left text-base text-zinc-400"></span>
                    </li>
                    <li
                        class="font-medium text-zinc-500"
                        aria-current="page"
                    >
                        @lang('shop::app.checkout.onepage.index.checkout')
                    </li>
                </ol>
            </nav>
        @endif

        {!! view_render_event('bagisto.shop.checkout.onepage.breadcrumbs.after') !!}

        <!-- Checkout Vue Component -->
        <v-checkout>
            <!-- Shimmer Effect -->
            <x-shop::shimmer.checkout.onepage />
        </v-checkout>
    </div>

    @pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-checkout-template"
        >
            <template v-if="! cart">
                <!-- Shimmer Effect -->
                <x-shop::shimmer.checkout.onepage />
            </template>

            <template v-else>
                <div class="mx-auto grid w-full min-w-0 max-w-[720px] grid-cols-1 gap-5 overflow-hidden pb-28 max-md:gap-4">
                    <!-- Top Collapsible Order Items Bar -->
                    <div class="min-w-0 max-w-full overflow-hidden rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm max-md:rounded-xl">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <button
                                type="button"
                                class="flex flex-1 items-center justify-between gap-3 text-start"
                                @click="showOrderItems = ! showOrderItems"
                            >
                                <div class="flex items-center gap-2">
                                    <span class="text-base font-semibold text-navyBlue max-md:text-sm">
                                        @lang('shop::app.checkout.onepage.summary.cart-summary')
                                    </span>

                                    <span class="rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-semibold text-navyBlue">
                                        @{{ Math.round(Number(cart.items_qty || 0)) }} @lang('shop::app.checkout.onepage.summary.items-unit')
                                    </span>

                                    <span
                                        class="text-xl text-navyBlue"
                                        :class="showOrderItems ? 'icon-arrow-up' : 'icon-arrow-down'"
                                    ></span>
                                </div>

                                <span class="text-base font-bold text-navyBlue max-md:text-sm">
                                    @{{ cart.formatted_grand_total }}
                                </span>
                            </button>

                            <a
                                href="{{ route('shop.checkout.cart.index') }}"
                                class="flex items-center gap-1 text-xs font-semibold text-toyBlue transition-all hover:underline hover:opacity-80"
                            >
                                @lang('shop::app.checkout.cart.mini-cart.view-cart')
                            </a>
                        </div>

                        <div
                            v-show="showOrderItems"
                            class="mt-4 grid gap-3 border-t border-zinc-100 pt-4"
                        >
                            <div
                                class="flex items-center gap-x-3"
                                v-for="item in cart.items"
                                :key="item.id"
                            >
                                {!! view_render_event('bagisto.shop.checkout.onepage.summary.item_image.before') !!}

                                <img
                                    class="h-16 w-16 rounded-lg object-cover"
                                    :src="item.base_image.small_image_url"
                                    :alt="item.name"
                                    width="64"
                                    height="64"
                                />

                                {!! view_render_event('bagisto.shop.checkout.onepage.summary.item_image.after') !!}

                                <div class="min-w-0 flex-1">
                                    {!! view_render_event('bagisto.shop.checkout.onepage.summary.item_name.before') !!}

                                    <p class="truncate text-sm font-medium text-navyBlue">
                                        @{{ item.name }}
                                    </p>

                                    {!! view_render_event('bagisto.shop.checkout.onepage.summary.item_name.after') !!}

                                    <p class="mt-1 flex flex-col text-sm text-zinc-600">
                                        <template v-if="displayTax.prices == 'including_tax'">
                                            @lang('shop::app.checkout.onepage.summary.price_and_qty', ['price' => '@{{ item.formatted_price_incl_tax }}', 'qty' => '@{{ item.quantity }}'])
                                        </template>

                                        <template v-else-if="displayTax.prices == 'both'">
                                            @lang('shop::app.checkout.onepage.summary.price_and_qty', ['price' => '@{{ item.formatted_price_incl_tax }}', 'qty' => '@{{ item.quantity }}'])

                                            <span class="text-xs font-normal">
                                                @lang('shop::app.checkout.onepage.summary.excl-tax')

                                                <span class="font-medium">@{{ item.formatted_total }}</span>
                                            </span>
                                        </template>

                                        <template v-else>
                                            @lang('shop::app.checkout.onepage.summary.price_and_qty', ['price' => '@{{ item.formatted_price }}', 'qty' => '@{{ item.quantity }}'])
                                        </template>

                                        <span
                                            v-if="parseFloat(item.discount_amount || 0) > 0"
                                            class="text-xs font-semibold text-emerald-700"
                                        >
                                            @lang('shop::app.products.view.build-bundle.save') @{{ item.formatted_discount_amount }}
                                        </span>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if (config('store_features.under_one_dinar.show_temu_checkout_offer', true))
                        <x-shop::checkout.temu-under-one-dinar />
                    @endif

                    @if (config('store_features.build_bundle.enabled', true))
                        <x-shop::checkout.build-bundle />
                    @endif

                    <div
                        class="grid min-w-0 max-w-full gap-5 overflow-hidden max-md:gap-4"
                        id="steps-container"
                    >
                        <!-- Included Addresses Blade File -->
                        @include('shop::checkout.onepage.address')

                        <!-- Included Payment Methods Blade File -->
                        @include('shop::checkout.onepage.payment')
                    </div>

                    <!-- Order Totals & Coupon Card -->
                    @include('shop::checkout.onepage.summary')

                    <!-- Fixed Bottom Confirm Button Bar (Web + Mobile) -->
                    <div
                        class="fixed inset-x-0 bottom-0 z-30 w-full max-w-full border-t border-zinc-200 bg-white/95 px-4 py-3 shadow-[0_-4px_16px_rgba(0,0,0,0.08)] backdrop-blur"
                        v-if="canPlaceOrder"
                    >
                        <div class="mx-auto flex w-full max-w-[720px] items-center justify-center">
                            <template v-if="cart.payment_method == 'paypal_smart_button'">
                                {!! view_render_event('bagisto.shop.checkout.onepage.summary.paypal_smart_button.before') !!}

                                <!-- Paypal Smart Button Vue Component -->
                                <v-paypal-smart-button></v-paypal-smart-button>

                                {!! view_render_event('bagisto.shop.checkout.onepage.summary.paypal_smart_button.after') !!}
                            </template>

                            <template v-else>
                                <x-shop::button
                                    type="button"
                                    class="primary-button w-full max-w-full rounded-xl bg-navyBlue px-8 py-3.5 text-base font-semibold"
                                    :title="trans('shop::app.checkout.onepage.summary.place-order')"
                                    ::disabled="isPlacingOrder"
                                    ::loading="isPlacingOrder"
                                    @click="placeOrder"
                                />
                            </template>
                        </div>
                    </div>
                </div>
            </template>
        </script>

        <script type="module">
            app.component('v-checkout', {
                template: '#v-checkout-template',

                data() {
                    return {
                        cart: null,

                        displayTax: {
                            prices: "{{ core()->getConfigData('sales.taxes.shopping_cart.display_prices') }}",

                            subtotal: "{{ core()->getConfigData('sales.taxes.shopping_cart.display_subtotal') }}",
                            
                            shipping: "{{ core()->getConfigData('sales.taxes.shopping_cart.display_shipping_amount') }}",
                        },

                        isPlacingOrder: false,

                        isProcessingCheckout: false,

                        currentStep: 'review',

                        shippingMethods: null,

                        paymentMethods: null,

                        selectedPaymentMethod: null,

                        canPlaceOrder: true,

                        hasSentBeginCheckout: false,

                        showOrderItems: true,
                    }
                },

                mounted() {
                    this.getCart();

                    this.$emitter.on('address-validation-failed', () => {
                        if (! this.isProcessingCheckout) {
                            this.isPlacingOrder = false;
                        }
                    });

                    this.$emitter.on('address-validated-ready', (data) => {
                        if (this.isProcessingCheckout) {
                            return;
                        }

                        this.processCompleteCheckout(data);
                    });
                },

                beforeUnmount() {
                    this.$emitter.off('address-validation-failed');
                    this.$emitter.off('address-validated-ready');
                },

                methods: {
                    getCart() {
                        this.$axios.get("{{ route('shop.checkout.onepage.summary') }}")
                            .then(response => {
                                this.cart = response.data.data;

                                if (this.cart?.payment_methods) {
                                    this.paymentMethods = this.cart.payment_methods;
                                }

                                if (!this.hasSentBeginCheckout) {
                                    this.pushBeginCheckout(this.cart);
                                    this.hasSentBeginCheckout = true;
                                }
                            })
                            .catch(error => {});
                    },

                    paymentSelected(payment) {
                        this.selectedPaymentMethod = payment.payment || payment.method || payment;
                    },

                    stepForward(step) {
                        this.currentStep = step;
                    },

                    stepProcessed(data) {
                        this.getCart();
                    },

                    placeOrder() {
                        if (this.isPlacingOrder || this.isProcessingCheckout) {
                            return;
                        }

                        this.isPlacingOrder = true;

                        // Trigger address validation and submission in the child address component
                        this.$emitter.emit('trigger-address-submit');
                    },

                    async processCompleteCheckout({ params, setErrors }) {
                        if (this.isProcessingCheckout) {
                            return;
                        }

                        this.isProcessingCheckout = true;
                        this.isPlacingOrder = true;

                        try {
                            // 1. Store Address
                            let addressResponse = await this.$axios.post('{{ route('shop.checkout.onepage.addresses.store') }}', params);

                            if (addressResponse.data.data?.redirect_url) {
                                window.location.href = addressResponse.data.data.redirect_url;
                                return;
                            }

                            // 2. Auto-select and save shipping rate if stockable items
                            if (this.cart.have_stockable_items) {
                                let shippingMethods = addressResponse.data.data?.shippingMethods || addressResponse.data?.shippingMethods;
                                let selectedRate = null;

                                if (shippingMethods) {
                                    if (shippingMethods.free?.rates?.length > 0) {
                                        selectedRate = shippingMethods.free.rates[0].method;
                                    } else {
                                        for (let carrier in shippingMethods) {
                                            if (shippingMethods[carrier].rates && shippingMethods[carrier].rates.length > 0) {
                                                selectedRate = shippingMethods[carrier].rates[0].method;
                                                break;
                                            }
                                        }
                                    }
                                }

                                if (! selectedRate) {
                                    selectedRate = 'flatrate_flatrate';
                                }

                                await this.$axios.post('{{ route('shop.checkout.onepage.shipping_methods.store') }}', {
                                    shipping_method: selectedRate,
                                });
                            }

                            // 3. Save selected payment method
                            let paymentMethod = this.selectedPaymentMethod;
                            if (! paymentMethod && this.paymentMethods && this.paymentMethods.length > 0) {
                                paymentMethod = this.paymentMethods[0].method || this.paymentMethods[0].payment;
                            }

                            if (paymentMethod) {
                                let methodCode = typeof paymentMethod === 'object' 
                                    ? (paymentMethod.method || paymentMethod.payment) 
                                    : paymentMethod;

                                await this.$axios.post('{{ route('shop.checkout.onepage.payment_methods.store') }}', {
                                    payment: { method: methodCode },
                                });
                            }

                            // 4. Create Order
                            let orderResponse = await this.$axios.post('{{ route('shop.checkout.onepage.orders.store') }}');

                            let redirectUrl = orderResponse.data.data?.redirect_url || orderResponse.data?.redirect_url;
                            let isRedirect = orderResponse.data.data?.redirect || orderResponse.data?.redirect;

                            if (isRedirect && redirectUrl) {
                                window.location.href = redirectUrl;
                            } else {
                                window.location.href = '{{ route('shop.checkout.onepage.success') }}';
                            }
                        } catch (error) {
                            this.isProcessingCheckout = false;
                            this.isPlacingOrder = false;

                            if (error.response?.status === 422 && setErrors && error.response.data?.errors) {
                                const errors = { ...error.response.data.errors };

                                ['billing', 'shipping'].forEach(type => {
                                    if (errors[type + '.phone']) {
                                        errors[type + '.phone_number'] = errors[type + '.phone'];
                                    }
                                });

                                setErrors(errors);

                                this.$emitter.emit('add-flash', {
                                    type: 'error',
                                    message: Object.values(errors).flat()[0] || error.response.data.message,
                                });

                                setTimeout(() => {
                                    const stepsContainer = document.getElementById('steps-container');
                                    const firstError = stepsContainer ? stepsContainer.querySelector('.text-red-500, [aria-invalid="true"]') : null;
                                    if (firstError) {
                                        firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                    }
                                }, 50);
                            } else {
                                let message = error.response?.data?.message || 'حدث خطأ أثناء معالجة الطلب، يرجى المحاولة مرة أخرى.';
                                this.$emitter.emit('add-flash', { type: 'error', message: message });
                            }
                        }
                    },

                    pushBeginCheckout(cart) {
                        if (!cart || !cart.items || cart.items.length === 0) return;
                        window.dataLayer = window.dataLayer || [];
                        window.dataLayer.push({ ecommerce: null });
                        
                        let items = cart.items.map((item, index) => {
                            let price = item.formatted_price ? parseFloat(item.formatted_price.replace(/[^0-9.]/g, '')) : 0;
                            return {
                                item_id: item.sku || item.product_url_key || item.id,
                                item_name: item.name,
                                price: price,
                                quantity: item.quantity,
                                index: index
                            };
                        });
                        
                        let total = cart.formatted_grand_total ? parseFloat(cart.formatted_grand_total.replace(/[^0-9.]/g, '')) : 0;
                        
                        window.dataLayer.push({
                            event: 'begin_checkout',
                            ecommerce: {
                                currency: '{{ core()->getCurrentCurrencyCode() }}',
                                value: total,
                                items: items
                            }
                        });
                    }
                },
            });
        </script>
    @endPushOnce
</x-shop::layouts>
