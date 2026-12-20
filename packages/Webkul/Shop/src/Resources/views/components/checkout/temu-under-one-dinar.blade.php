<v-temu-checkout-offer
    :cart="cart"
    @item-added="getCart"
></v-temu-checkout-offer>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-temu-checkout-offer-template"
    >
        <div v-if="cart" class="min-w-0 max-w-full overflow-hidden">
            <!-- Progress Bar Card (Below Threshold) -->
            <div
                v-if="! isUnlocked"
                class="min-w-0 max-w-full overflow-hidden rounded-2xl border border-amber-200 bg-amber-50/70 p-4 shadow-sm max-md:rounded-xl"
            >
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="text-lg">🎁</span>
                        <p class="text-xs font-semibold text-amber-900 sm:text-sm">
                            @{{ progressText }}
                        </p>
                    </div>

                    <span class="flex-shrink-0 rounded-full bg-amber-200/70 px-2.5 py-0.5 text-xs font-bold text-amber-900">
                        @{{ progressPercent }}%
                    </span>
                </div>

                <div class="mt-2.5 h-2.5 w-full overflow-hidden rounded-full bg-amber-100">
                    <div
                        class="h-full rounded-full bg-amber-500 transition-all duration-300"
                        :style="{ width: progressPercent + '%' }"
                    ></div>
                </div>
            </div>

            <!-- Celebratory Winner Card (Unlocked >= Threshold) -->
            <div
                v-else-if="products.length"
                class="min-w-0 max-w-full overflow-hidden rounded-2xl border-2 border-emerald-400 bg-emerald-50/50 p-4 shadow-sm max-md:rounded-xl"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-0.5 text-[11px] font-bold text-white">
                            🎉 @lang('shop::app.checkout.onepage.summary.temu-won-badge')
                        </span>

                        <h3 class="mt-1.5 text-base font-bold text-navyBlue max-md:text-sm">
                            @lang('shop::app.checkout.onepage.summary.temu-won-title')
                        </h3>

                        <p class="text-xs text-zinc-600">
                            @lang('shop::app.checkout.onepage.summary.temu-won-subtitle')
                        </p>
                    </div>

                    <button
                        type="button"
                        class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-full bg-white text-emerald-700 shadow-sm hover:bg-emerald-100"
                        @click="isExpanded = ! isExpanded"
                        aria-label="Toggle offers"
                    >
                        <span
                            class="text-xl"
                            :class="isExpanded ? 'icon-arrow-up' : 'icon-arrow-down'"
                        ></span>
                    </button>
                </div>

                <div
                    v-show="isExpanded"
                    class="mt-3 flex gap-3 overflow-x-auto pb-2 snap-x"
                >
                    <div
                        v-for="product in products"
                        :key="product.id"
                        class="flex w-36 flex-shrink-0 snap-start flex-col justify-between rounded-xl border border-emerald-200 bg-white p-2.5 shadow-sm"
                    >
                        <a
                            :href="product.url_key ? ('/' + product.url_key) : '#'"
                            target="_blank"
                            class="block overflow-hidden rounded-lg bg-zinc-50"
                        >
                            <img
                                :src="product.base_image?.medium_image_url || product.base_image?.small_image_url"
                                :alt="product.name"
                                class="h-24 w-full object-contain"
                                loading="lazy"
                            />
                        </a>

                        <div class="mt-2 flex flex-1 flex-col justify-between gap-1.5">
                            <p class="line-clamp-2 text-xs font-medium text-navyBlue">
                                @{{ product.name }}
                            </p>

                            <div
                                class="text-xs font-bold text-emerald-700"
                                v-html="product.price_html"
                            ></div>

                            <button
                                type="button"
                                class="w-full rounded-lg bg-emerald-600 px-2 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
                                :disabled="addingId === product.id || ! product.is_saleable"
                                @click="addOfferProduct(product)"
                            >
                                <span v-if="addingId === product.id">...</span>
                                <span v-else-if="! product.is_saleable">@lang('shop::app.products.view.out-of-stock')</span>
                                <span v-else>+ @lang('shop::app.checkout.onepage.summary.temu-add-btn')</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-temu-checkout-offer', {
            template: '#v-temu-checkout-offer-template',

            props: ['cart'],

            emits: ['item-added'],

            data() {
                return {
                    products: [],
                    addingId: null,
                    isExpanded: true,
                    hasLoaded: false,
                    minThreshold: {{ (float) config('store_features.under_one_dinar.min_cart_subtotal', 10.0) }},
                };
            },

            computed: {
                qualifyingSubTotal() {
                    return parseFloat(this.cart?.sub_total || 0);
                },

                isUnlocked() {
                    return this.qualifyingSubTotal >= this.minThreshold;
                },

                remainingAmount() {
                    return Math.max(0, this.minThreshold - this.qualifyingSubTotal);
                },

                progressPercent() {
                    if (this.minThreshold <= 0) {
                        return 100;
                    }

                    return Math.min(100, Math.round((this.qualifyingSubTotal / this.minThreshold) * 100));
                },

                progressText() {
                    return "@lang('shop::app.checkout.onepage.summary.temu-progress-title')"
                        .replace(':amount', this.$shop.formatPrice(this.remainingAmount));
                },
            },

            watch: {
                isUnlocked: {
                    immediate: true,
                    handler(unlocked) {
                        if (unlocked && ! this.hasLoaded) {
                            this.fetchProducts();
                        }
                    },
                },
            },

            methods: {
                fetchProducts() {
                    this.hasLoaded = true;

                    this.$axios.get("{{ route('shop.api.products.under_one_dinar.index') }}")
                        .then((response) => {
                            this.products = response.data.data || [];
                        })
                        .catch(() => {
                            this.hasLoaded = false;
                        });
                },

                addOfferProduct(product) {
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

                            this.$emit('item-added');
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
