@props(['product'])

@php
    $tiers = config('store_features.build_bundle.tiers', [
        1 => ['discount_percent' => 0, 'popular' => false],
        2 => ['discount_percent' => 5, 'popular' => false],
        3 => ['discount_percent' => 10, 'popular' => false],
        4 => ['discount_percent' => 15, 'popular' => true],
        5 => ['discount_percent' => 20, 'popular' => false],
    ]);

    $baseProductData = [
        'id' => $product->id,
        'name' => $product->name,
        'price' => (float) ($product->getTypeInstance()->getMinimalPrice()),
        'formatted_price' => core()->currency($product->getTypeInstance()->getMinimalPrice()),
        'image' => product_image()->getProductBaseImage($product)['small_image_url'] ?? '',
    ];
@endphp

<v-build-bundle
    :base-product='@json($baseProductData)'
    :tiers='@json($tiers)'
></v-build-bundle>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-build-bundle-template"
    >
        <div class="mt-6 rounded-2xl border border-zinc-200 bg-zinc-50/70 p-4 max-sm:p-3.5">
            <!-- Section Header -->
            <div class="mb-3">
                <h3 class="text-base font-bold text-navyBlue">
                    @lang('shop::app.products.view.build-bundle.title')
                </h3>
                <p class="text-xs text-zinc-500">
                    @lang('shop::app.products.view.build-bundle.subtitle')
                </p>
            </div>

            <!-- Tier Options -->
            <div class="grid gap-2.5">
                <div
                    v-for="(tierConfig, countKey) in tiers"
                    :key="countKey"
                    class="rounded-xl border bg-white p-3 transition-all cursor-pointer"
                    :class="selectedCount === Number(countKey) ? 'border-navyBlue ring-1 ring-navyBlue shadow-sm' : 'border-zinc-200 hover:border-zinc-300'"
                    @click="selectTier(Number(countKey))"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex h-4 w-4 items-center justify-center rounded-full border"
                                :class="selectedCount === Number(countKey) ? 'border-navyBlue' : 'border-zinc-300'"
                            >
                                <span
                                    v-if="selectedCount === Number(countKey)"
                                    class="h-2 w-2 rounded-full bg-navyBlue"
                                ></span>
                            </span>

                            <span class="text-sm font-semibold text-navyBlue">
                                @{{ tierLabel(Number(countKey)) }}
                            </span>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <span
                                v-if="tierConfig.discount_percent > 0"
                                class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700"
                            >
                                @lang('shop::app.products.view.build-bundle.save') @{{ tierConfig.discount_percent }}%
                            </span>

                            <span
                                v-if="tierConfig.popular"
                                class="rounded-full bg-navyBlue px-2 py-0.5 text-[11px] font-semibold text-white"
                            >
                                @lang('shop::app.products.view.build-bundle.most-popular')
                            </span>
                        </div>
                    </div>

                    <!-- Expanded Slots when selected and count > 1 -->
                    <div
                        v-if="selectedCount === Number(countKey) && selectedCount > 1"
                        class="mt-3 grid gap-2 border-t border-zinc-100 pt-3"
                        @click.stop
                    >
                        <!-- Piece 1 (Current Product) -->
                        <div class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-2">
                            <img
                                :src="baseProduct.image"
                                :alt="baseProduct.name"
                                class="h-12 w-12 rounded-md object-contain bg-white"
                            />
                            <div class="min-w-0 flex-1">
                                <p class="text-[11px] font-medium text-zinc-500">
                                    @lang('shop::app.products.view.build-bundle.piece-number', ['number' => 1])
                                </p>
                                <p class="truncate text-xs font-semibold text-navyBlue">
                                    @{{ baseProduct.name }}
                                </p>
                                <p class="text-xs font-bold text-zinc-700">
                                    @{{ baseProduct.formatted_price }}
                                </p>
                            </div>
                        </div>

                        <!-- Extra Pieces 2..N -->
                        <div
                            v-for="slotIndex in (selectedCount - 1)"
                            :key="slotIndex"
                        >
                            <!-- Filled Slot -->
                            <div
                                v-if="selectedExtras[slotIndex - 1]"
                                class="flex items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50/40 p-2"
                            >
                                <img
                                    :src="selectedExtras[slotIndex - 1].base_image?.small_image_url"
                                    :alt="selectedExtras[slotIndex - 1].name"
                                    class="h-12 w-12 rounded-md object-contain bg-white"
                                />
                                <div class="min-w-0 flex-1">
                                    <p class="text-[11px] font-medium text-zinc-500">
                                        @lang('shop::app.products.view.build-bundle.piece') #@{{ slotIndex + 1 }}
                                    </p>
                                    <p class="truncate text-xs font-semibold text-navyBlue">
                                        @{{ selectedExtras[slotIndex - 1].name }}
                                    </p>
                                    <p
                                        class="text-xs font-bold text-zinc-700"
                                        v-html="selectedExtras[slotIndex - 1].price_html"
                                    ></p>
                                </div>

                                <button
                                    type="button"
                                    class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1 text-[11px] font-medium text-navyBlue hover:bg-zinc-100"
                                    @click="openPicker(slotIndex - 1)"
                                >
                                    @lang('shop::app.products.view.build-bundle.change')
                                </button>
                            </div>

                            <!-- Empty Slot -->
                            <button
                                v-else
                                type="button"
                                class="flex w-full items-center justify-between rounded-lg border border-dashed border-navyBlue/40 bg-white p-2.5 text-start transition hover:border-navyBlue hover:bg-blue-50/30"
                                @click="openPicker(slotIndex - 1)"
                            >
                                <div class="flex items-center gap-2.5">
                                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-zinc-100 text-lg font-bold text-navyBlue">
                                        +
                                    </span>
                                    <div>
                                        <p class="text-xs font-semibold text-navyBlue">
                                            @lang('shop::app.products.view.build-bundle.choose-piece') (@{{ slotIndex + 1 }})
                                        </p>
                                        <p class="text-[11px] text-zinc-500">
                                            @lang('shop::app.products.view.build-bundle.from-any-category')
                                        </p>
                                    </div>
                                </div>

                                <span class="icon-arrow-right rtl:icon-arrow-left text-base text-zinc-400"></span>
                            </button>
                        </div>

                        <!-- Bundle Summary & Add Button -->
                        <div class="mt-2 flex flex-col gap-2 rounded-xl bg-zinc-100/80 p-3">
                            <div
                                v-if="savingsAmount > 0"
                                class="flex items-center justify-between text-xs font-semibold text-emerald-700"
                            >
                                <span>@lang('shop::app.products.view.build-bundle.you-save')</span>
                                <span>@{{ formatCurrency(savingsAmount) }}</span>
                            </div>

                            <div class="flex items-center justify-between text-sm font-bold text-navyBlue">
                                <span>@lang('shop::app.products.view.build-bundle.bundle-total')</span>
                                <span>@{{ formatCurrency(discountedTotal) }}</span>
                            </div>

                            <button
                                type="button"
                                class="mt-1 w-full rounded-xl bg-navyBlue py-2.5 text-sm font-semibold text-white transition hover:opacity-95 disabled:opacity-50"
                                :disabled="! isBundleComplete || isSubmitting"
                                @click="addBundleToCart"
                            >
                                <span v-if="isSubmitting">...</span>
                                <span v-else>@lang('shop::app.products.view.build-bundle.add-bundle')</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Product Picker Modal -->
            <div
                v-if="pickerOpen"
                class="fixed inset-0 z-[999] flex items-end justify-center bg-black/50 backdrop-blur-[2px] sm:items-center sm:p-4"
                @click.self="pickerOpen = false"
            >
                <div class="flex max-h-[85vh] w-full max-w-2xl flex-col rounded-t-3xl bg-white p-4 shadow-2xl sm:rounded-2xl">
                    <!-- Search Header -->
                    <div class="flex items-center gap-2 border-b border-zinc-100 pb-3">
                        <div class="relative flex-1">
                            <input
                                type="text"
                                v-model="searchQuery"
                                @input="debouncedSearch"
                                class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-2 text-sm focus:border-navyBlue focus:bg-white focus:outline-none"
                                placeholder="@lang('shop::app.products.view.build-bundle.search-placeholder')"
                            />
                        </div>

                        <button
                            type="button"
                            class="flex h-9 w-9 items-center justify-center rounded-full bg-zinc-100 text-zinc-600 hover:bg-zinc-200"
                            @click="pickerOpen = false"
                        >
                            <span class="icon-cancel text-lg"></span>
                        </button>
                    </div>

                    <!-- Category Filter Pills -->
                    <div class="mt-3 flex gap-2 overflow-x-auto pb-2">
                        <button
                            type="button"
                            class="whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold transition"
                            :class="selectedCategoryId === null ? 'bg-navyBlue text-white' : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200'"
                            @click="selectCategory(null)"
                        >
                            @lang('shop::app.products.view.build-bundle.all-categories')
                        </button>

                        <button
                            v-for="cat in categories"
                            :key="cat.id"
                            type="button"
                            class="whitespace-nowrap rounded-full px-3 py-1 text-xs font-semibold transition"
                            :class="selectedCategoryId === cat.id ? 'bg-navyBlue text-white' : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200'"
                            @click="selectCategory(cat.id)"
                        >
                            @{{ cat.name }}
                        </button>
                    </div>

                    <!-- Products Grid -->
                    <div class="mt-2 grid flex-1 grid-cols-2 gap-3 overflow-y-auto py-1 sm:grid-cols-3">
                        <div
                            v-if="isLoadingProducts"
                            class="col-span-full py-10 text-center text-sm text-zinc-500"
                        >
                            ...
                        </div>

                        <div
                            v-else-if="! pickerProducts.length"
                            class="col-span-full py-10 text-center text-sm text-zinc-500"
                        >
                            @lang('shop::app.products.view.build-bundle.no-products')
                        </div>

                        <button
                            v-else
                            v-for="item in pickerProducts"
                            :key="item.id"
                            type="button"
                            class="flex flex-col justify-between rounded-xl border border-zinc-200 bg-white p-2.5 text-start transition hover:border-navyBlue hover:shadow-sm"
                            @click="pickProduct(item)"
                        >
                            <img
                                :src="item.base_image?.medium_image_url || item.base_image?.small_image_url"
                                :alt="item.name"
                                class="h-28 w-full rounded-lg bg-zinc-50 object-contain"
                                loading="lazy"
                            />
                            <p class="mt-2 line-clamp-2 text-xs font-semibold text-navyBlue">
                                @{{ item.name }}
                            </p>
                            <p
                                class="mt-1 text-xs font-bold text-emerald-700"
                                v-html="item.price_html"
                            ></p>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-build-bundle', {
            template: '#v-build-bundle-template',

            props: ['baseProduct', 'tiers'],

            data() {
                return {
                    selectedCount: 1,
                    selectedExtras: [],
                    pickerOpen: false,
                    activeSlotIndex: 0,
                    searchQuery: '',
                    selectedCategoryId: null,
                    categories: [],
                    pickerProducts: [],
                    isLoadingProducts: false,
                    isSubmitting: false,
                    searchTimer: null,
                };
            },

            computed: {
                currentDiscountPercent() {
                    return Number(this.tiers[this.selectedCount]?.discount_percent || 0);
                },

                rawTotal() {
                    let total = Number(this.baseProduct.price || 0);

                    for (let i = 0; i < this.selectedCount - 1; i++) {
                        if (this.selectedExtras[i]) {
                            total += Number(this.selectedExtras[i].price || 0);
                        }
                    }

                    return total;
                },

                savingsAmount() {
                    return (this.rawTotal * this.currentDiscountPercent) / 100;
                },

                discountedTotal() {
                    return Math.max(0, this.rawTotal - this.savingsAmount);
                },

                isBundleComplete() {
                    if (this.selectedCount <= 1) {
                        return true;
                    }

                    for (let i = 0; i < this.selectedCount - 1; i++) {
                        if (! this.selectedExtras[i]) {
                            return false;
                        }
                    }

                    return true;
                },
            },

            methods: {
                tierLabel(count) {
                    const labels = {
                        1: "@lang('shop::app.products.view.build-bundle.one-piece')",
                        2: "@lang('shop::app.products.view.build-bundle.two-pieces')",
                        3: "@lang('shop::app.products.view.build-bundle.three-pieces')",
                        4: "@lang('shop::app.products.view.build-bundle.four-pieces')",
                        5: "@lang('shop::app.products.view.build-bundle.five-pieces')",
                    };

                    return labels[count] || count;
                },

                selectTier(count) {
                    this.selectedCount = count;
                },

                openPicker(slotIndex) {
                    this.activeSlotIndex = slotIndex;
                    this.pickerOpen = true;

                    if (! this.categories.length) {
                        const underOneSlug = @json(config('store_features.under_one_dinar.slug', 'under-1-dinar'));

                        this.$axios.get("{{ route('shop.api.categories.tree') }}")
                            .then((res) => {
                                this.categories = (res.data.data || []).filter((c) => c.slug !== underOneSlug);
                            })
                            .catch(() => {});
                    }

                    this.fetchPickerProducts();
                },

                selectCategory(categoryId) {
                    this.selectedCategoryId = categoryId;
                    this.fetchPickerProducts();
                },

                debouncedSearch() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => {
                        this.fetchPickerProducts();
                    }, 300);
                },

                fetchPickerProducts() {
                    this.isLoadingProducts = true;

                    const params = {
                        limit: 18,
                        exclude_under_one_dinar: 1,
                    };

                    if (this.searchQuery.trim()) {
                        params.query = this.searchQuery.trim();
                    }

                    if (this.selectedCategoryId) {
                        params.category_id = this.selectedCategoryId;
                    }

                    this.$axios.get("{{ route('shop.api.products.index') }}", { params })
                        .then((res) => {
                            this.pickerProducts = (res.data.data || []).filter((p) => p.is_saleable);
                        })
                        .catch(() => {})
                        .finally(() => {
                            this.isLoadingProducts = false;
                        });
                },

                pickProduct(item) {
                    this.selectedExtras[this.activeSlotIndex] = item;
                    this.pickerOpen = false;
                },

                formatCurrency(amount) {
                    return this.$shop.formatPrice(amount);
                },

                addBundleToCart() {
                    if (! this.isBundleComplete || this.isSubmitting) {
                        return;
                    }

                    this.isSubmitting = true;

                    const productIds = [this.baseProduct.id];

                    for (let i = 0; i < this.selectedCount - 1; i++) {
                        productIds.push(this.selectedExtras[i].id);
                    }

                    this.$axios.post("{{ route('shop.api.checkout.cart.bundle.store') }}", {
                        product_ids: productIds,
                    })
                        .then((response) => {
                            this.$emitter.emit('update-mini-cart', response.data.data);
                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: response.data.message,
                            });
                        })
                        .catch((error) => {
                            this.$emitter.emit('add-flash', {
                                type: 'warning',
                                message: error.response?.data?.message || 'Error',
                            });
                        })
                        .finally(() => {
                            this.isSubmitting = false;
                        });
                },
            },
        });
    </script>
@endPushOnce
