<v-under-one-dinar-upsell></v-under-one-dinar-upsell>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-under-one-dinar-upsell-template"
    >
        <div
            v-if="isOpen && products.length"
            class="fixed inset-0 z-[999] flex items-end justify-center bg-black/50 backdrop-blur-[2px] sm:items-center sm:p-4"
            @click.self="dismiss"
        >
            <div class="w-full max-w-2xl rounded-t-3xl bg-white p-5 shadow-2xl sm:rounded-2xl max-h-[85vh] flex flex-col">
                <!-- Header -->
                <div class="flex items-start justify-between gap-3 border-b border-zinc-100 pb-3.5">
                    <div>
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                            🎉 @lang('shop::app.checkout.cart.under-one-dinar-unlocked')
                        </span>
                        <h3 class="mt-1.5 text-lg font-bold text-navyBlue max-sm:text-base">
                            @lang('shop::app.checkout.cart.under-one-dinar-title')
                        </h3>
                        <p class="text-xs text-zinc-500">
                            @lang('shop::app.checkout.cart.under-one-dinar-subtitle')
                        </p>
                    </div>

                    <button
                        type="button"
                        class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full bg-zinc-100 text-zinc-600 hover:bg-zinc-200"
                        @click="dismiss"
                        aria-label="Close"
                    >
                        <span class="icon-cancel text-lg"></span>
                    </button>
                </div>

                <!-- Scrollable Products Row/Grid -->
                <div class="mt-4 flex gap-3 overflow-x-auto pb-2 snap-x sm:grid sm:grid-cols-3 sm:overflow-y-auto sm:overflow-x-hidden">
                    <div
                        v-for="product in products"
                        :key="product.id"
                        class="flex w-40 flex-shrink-0 snap-start flex-col justify-between rounded-xl border border-zinc-200 bg-white p-2.5 shadow-sm sm:w-auto"
                    >
                        <a
                            :href="product.url_key ? ('/' + product.url_key) : '#'"
                            class="block overflow-hidden rounded-lg bg-zinc-50"
                        >
                            <img
                                :src="product.base_image?.medium_image_url || product.base_image?.small_image_url"
                                :alt="product.name"
                                class="h-28 w-full object-contain"
                                loading="lazy"
                            />
                        </a>

                        <div class="mt-2 flex flex-1 flex-col justify-between gap-2">
                            <p class="line-clamp-2 text-xs font-medium text-navyBlue">
                                @{{ product.name }}
                            </p>

                            <div class="flex items-center justify-between gap-1">
                                <span
                                    class="text-xs font-bold text-emerald-700"
                                    v-html="product.price_html"
                                ></span>
                            </div>

                            <button
                                type="button"
                                class="w-full rounded-lg bg-navyBlue px-2.5 py-1.5 text-xs font-semibold text-white transition hover:opacity-90 disabled:opacity-50"
                                :disabled="addingId === product.id || ! product.is_saleable"
                                @click="addToCart(product)"
                            >
                                <span v-if="addingId === product.id">...</span>
                                <span v-else-if="! product.is_saleable">@lang('shop::app.products.view.out-of-stock')</span>
                                <span v-else>+ @lang('shop::app.components.products.card.add-to-cart')</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="mt-3 flex items-center justify-between border-t border-zinc-100 pt-3">
                    <button
                        type="button"
                        class="text-xs font-medium text-zinc-500 hover:text-zinc-800"
                        @click="dismiss"
                    >
                        @lang('shop::app.checkout.cart.under-one-dinar-later')
                    </button>

                    <a
                        href="{{ route('shop.checkout.cart.index') }}"
                        class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700"
                    >
                        @lang('shop::app.checkout.cart.mini-cart.view-cart')
                    </a>
                </div>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-under-one-dinar-upsell', {
            template: '#v-under-one-dinar-upsell-template',

            data() {
                return {
                    isOpen: false,
                    products: [],
                    addingId: null,
                    autoOpenOnBrowse: @json((bool) config('store_features.under_one_dinar.show_popup_on_browse', false)),
                    minThreshold: {{ (float) config('store_features.under_one_dinar.min_cart_subtotal', 10.0) }},
                    storageKey: 'bonbon_under_one_dinar_dismissed',
                };
            },

            mounted() {
                this.$emitter.on('update-mini-cart', (cart) => {
                    this.handleCartUpdate(cart);
                });

                this.$emitter.on('open-under-one-dinar-upsell', () => {
                    this.openManual();
                });
            },

            methods: {
                handleCartUpdate(cart) {
                    if (! this.autoOpenOnBrowse) {
                        return;
                    }

                    if (! cart || parseFloat(cart.sub_total || 0) < this.minThreshold) {
                        sessionStorage.removeItem(this.storageKey);
                        this.isOpen = false;
                        return;
                    }

                    if (sessionStorage.getItem(this.storageKey) === '1') {
                        return;
                    }

                    this.fetchAndOpen();
                },

                openManual() {
                    sessionStorage.removeItem(this.storageKey);
                    this.fetchAndOpen();
                },

                fetchAndOpen() {
                    if (this.products.length) {
                        this.isOpen = true;
                        return;
                    }

                    this.$axios.get("{{ route('shop.api.products.under_one_dinar.index') }}")
                        .then((response) => {
                            this.products = response.data.data || [];

                            if (this.products.length) {
                                this.isOpen = true;
                            }
                        })
                        .catch(() => {});
                },

                dismiss() {
                    this.isOpen = false;
                    sessionStorage.setItem(this.storageKey, '1');
                },

                addToCart(product) {
                    this.addingId = product.id;

                    this.$axios.post("{{ route('shop.api.checkout.cart.store') }}", {
                        product_id: product.id,
                        quantity: 1,
                    })
                        .then((response) => {
                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: response.data.message,
                            });

                            this.$emitter.emit('update-mini-cart', response.data.data);
                        })
                        .catch((error) => {
                            this.$emitter.emit('add-flash', {
                                type: 'warning',
                                message: error.response?.data?.message || 'Error',
                            });
                        })
                        .finally(() => {
                            this.addingId = null;
                        });
                },
            },
        });
    </script>
@endPushOnce
