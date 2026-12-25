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
        'price' => (float) core()->convertPrice($product->getTypeInstance()->getMinimalPrice()),
        'formatted_price' => core()->currency($product->getTypeInstance()->getMinimalPrice()),
        'image' => product_image()->getProductBaseImage($product)['small_image_url'] ?? '',
    ];
@endphp

<v-build-bundle
    :base-product='@json($baseProductData)'
    :tiers='@json($tiers)'
></v-build-bundle>

@pushOnce('styles')
    <style>
        .bonbon-bundle-cats {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            min-height: 52px;
            overflow-x: auto;
            overflow-y: hidden;
            padding: 0.5rem 0.125rem;
            -webkit-overflow-scrolling: touch;
            touch-action: pan-x;
            overscroll-behavior-x: contain;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }

        .bonbon-bundle-cats::-webkit-scrollbar {
            display: none;
            width: 0;
            height: 0;
        }

        .bonbon-bundle-cat-pill {
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 38px;
            padding: 0.5rem 1rem;
            font-size: 0.85rem;
            line-height: 1.4;
            font-weight: 700;
            border-radius: 9999px;
            white-space: nowrap;
            border: 1px solid #e4e4e7;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        }

        .bonbon-bundle-cat-pill.is-active {
            background-color: #060C3B;
            border-color: #060C3B;
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(6, 12, 59, 0.18);
        }

        .bonbon-bundle-cat-pill.is-inactive {
            background-color: #f4f4f5;
            border-color: #e4e4e7;
            color: #060C3B;
        }

        .bonbon-bundle-cat-pill.is-inactive:hover {
            background-color: #e4e4e7;
        }
    </style>
@endPushOnce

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
                    <div
                        class="flex items-center gap-2 border-b border-zinc-100 pb-3"
                        style="flex-shrink: 0;"
                    >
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
                            style="flex-shrink: 0;"
                            @click="pickerOpen = false"
                        >
                            <span class="icon-cancel text-lg"></span>
                        </button>
                    </div>

                    <!-- Category Filter Pills -->
                    <div
                        ref="categoryStrip"
                        class="bonbon-bundle-cats mt-2 border-b border-zinc-100"
                        @wheel="onCategoryWheel"
                    >
                        <button
                            type="button"
                            class="bonbon-bundle-cat-pill"
                            :class="selectedCategoryId === null ? 'is-active' : 'is-inactive'"
                            @click="selectCategory(null, $event)"
                        >
                            @lang('shop::app.products.view.build-bundle.all-categories')
                        </button>

                        <button
                            v-for="cat in categories"
                            :key="cat.id"
                            type="button"
                            class="bonbon-bundle-cat-pill"
                            :class="selectedCategoryId === cat.id ? 'is-active' : 'is-inactive'"
                            @click="selectCategory(cat.id, $event)"
                        >
                            @{{ cat.name }}
                        </button>
                    </div>

                    <!-- Products Grid -->
                    <div
                        ref="pickerGrid"
                        class="mt-2 flex-1 overflow-y-auto py-1"
                        style="min-height: 0;"
                        @scroll.passive="onPickerScroll"
                    >
                        <div
                            v-if="isLoadingProducts"
                            class="py-10 text-center text-sm text-zinc-500"
                        >
                            @lang('shop::app.categories.filters.search.loading')
                        </div>

                        <div
                            v-else-if="! pickerProducts.length"
                            class="py-10 text-center text-sm text-zinc-500"
                        >
                            @lang('shop::app.products.view.build-bundle.no-products')
                        </div>

                        <template v-else>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                <button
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

                            <div
                                v-if="hasMorePages"
                                class="mt-3 py-2 text-center"
                            >
                                <span
                                    v-if="isLoadingMore"
                                    class="text-xs font-semibold text-zinc-500"
                                >
                                    @lang('shop::app.categories.filters.search.loading')
                                </span>

                                <button
                                    v-else
                                    type="button"
                                    class="rounded-xl border border-zinc-200 bg-zinc-100 px-4 py-2 text-xs font-semibold text-navyBlue transition hover:bg-zinc-200"
                                    @click="loadMorePickerProducts"
                                >
                                    @lang('shop::app.categories.view.load-more')
                                </button>
                            </div>
                        </template>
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
                    currentPage: 1,
                    lastPage: 1,
                    isLoadingProducts: false,
                    isLoadingMore: false,
                    isSubmitting: false,
                    searchTimer: null,
                    fetchRequestId: 0,
                };
            },

            computed: {
                hasMorePages() {
                    return this.currentPage < this.lastPage;
                },

                currentDiscountPercent() {
                    return Number(this.tiers[this.selectedCount]?.discount_percent || 0);
                },

                rawTotal() {
                    let total = Number(this.baseProduct.price || 0);

                    for (let i = 0; i < this.selectedCount - 1; i++) {
                        const extra = this.selectedExtras[i];

                        if (extra) {
                            total += Number(extra.prices?.final?.price ?? extra.price ?? 0);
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

                    this.resetAndFetchPickerProducts();
                },

                selectCategory(categoryId, event = null) {
                    this.selectedCategoryId = categoryId;

                    if (event?.currentTarget?.scrollIntoView) {
                        event.currentTarget.scrollIntoView({
                            behavior: 'smooth',
                            inline: 'center',
                            block: 'nearest',
                        });
                    }

                    this.resetAndFetchPickerProducts();
                },

                onCategoryWheel(event) {
                    const el = this.$refs.categoryStrip;

                    if (! el) {
                        return;
                    }

                    if (Math.abs(event.deltaY) > Math.abs(event.deltaX)) {
                        event.preventDefault();
                        el.scrollLeft += event.deltaY;
                    }
                },

                debouncedSearch() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => {
                        this.resetAndFetchPickerProducts();
                    }, 300);
                },

                resetAndFetchPickerProducts() {
                    if (this.$refs.pickerGrid) {
                        this.$refs.pickerGrid.scrollTop = 0;
                    }

                    this.fetchPickerProducts(1);
                },

                collectCategoryIds(category) {
                    const underOneSlug = @json(config('store_features.under_one_dinar.slug', 'under-1-dinar'));
                    const ids = [];

                    const walk = (node) => {
                        if (! node || node.slug === underOneSlug) {
                            return;
                        }

                        if (node.id) {
                            ids.push(node.id);
                        }

                        if (Array.isArray(node.children)) {
                            node.children.forEach(walk);
                        }
                    };

                    walk(category);

                    return ids;
                },

                resolveSelectedCategoryParam() {
                    if (! this.selectedCategoryId) {
                        return null;
                    }

                    const selected = this.categories.find((c) => c.id === this.selectedCategoryId);

                    if (! selected) {
                        return String(this.selectedCategoryId);
                    }

                    const ids = this.collectCategoryIds(selected);

                    return ids.length ? ids.join(',') : String(this.selectedCategoryId);
                },

                onPickerScroll(event) {
                    const el = event.target;

                    if (! el || ! this.hasMorePages || this.isLoadingProducts || this.isLoadingMore) {
                        return;
                    }

                    if (el.scrollTop + el.clientHeight >= el.scrollHeight - 280) {
                        this.loadMorePickerProducts();
                    }
                },

                loadMorePickerProducts() {
                    if (! this.hasMorePages || this.isLoadingProducts || this.isLoadingMore) {
                        return;
                    }

                    this.fetchPickerProducts(this.currentPage + 1);
                },

                maybeFillPickerViewport() {
                    const el = this.$refs.pickerGrid;

                    if (! el || ! this.pickerOpen || ! this.hasMorePages || this.isLoadingProducts || this.isLoadingMore) {
                        return;
                    }

                    if (el.scrollHeight <= el.clientHeight + 80) {
                        this.loadMorePickerProducts();
                    }
                },

                fetchPickerProducts(page = 1) {
                    const isFirstPage = page === 1;
                    const requestId = ++this.fetchRequestId;

                    if (isFirstPage) {
                        this.isLoadingProducts = true;
                        this.isLoadingMore = false;
                        this.currentPage = 1;
                        this.lastPage = 1;
                    } else {
                        this.isLoadingMore = true;
                    }

                    const params = {
                        page,
                        limit: 24,
                        exclude_under_one_dinar: 1,
                    };

                    if (this.searchQuery.trim()) {
                        params.query = this.searchQuery.trim();
                    }

                    const categoryParam = this.resolveSelectedCategoryParam();

                    if (categoryParam) {
                        params.category_id = categoryParam;
                    }

                    this.$axios.get("{{ route('shop.api.products.index') }}", { params })
                        .then((res) => {
                            if (requestId !== this.fetchRequestId) {
                                return;
                            }

                            const incoming = (res.data.data || []).filter((p) => p.is_saleable);
                            const meta = res.data.meta || {};

                            this.currentPage = Number(meta.current_page || page);
                            this.lastPage = Number(meta.last_page || this.currentPage);

                            if (isFirstPage) {
                                this.pickerProducts = incoming;
                            } else {
                                const existingIds = new Set(this.pickerProducts.map((p) => p.id));
                                const uniqueIncoming = incoming.filter((p) => ! existingIds.has(p.id));

                                this.pickerProducts = [...this.pickerProducts, ...uniqueIncoming];
                            }

                            this.isLoadingProducts = false;
                            this.isLoadingMore = false;

                            this.$nextTick(() => {
                                this.maybeFillPickerViewport();
                            });
                        })
                        .catch(() => {
                            if (requestId === this.fetchRequestId) {
                                this.isLoadingProducts = false;
                                this.isLoadingMore = false;
                            }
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
