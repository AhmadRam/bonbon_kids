@php
    $tiers = config('store_features.build_bundle.tiers', [
        1 => ['discount_percent' => 0, 'popular' => false],
        2 => ['discount_percent' => 5, 'popular' => false],
        3 => ['discount_percent' => 10, 'popular' => false],
        4 => ['discount_percent' => 15, 'popular' => true],
        5 => ['discount_percent' => 20, 'popular' => false],
    ]);
@endphp

<v-checkout-build-bundle
    :cart="cart"
    :tiers='@json($tiers)'
    @bundle-added="getCart"
></v-checkout-build-bundle>

@pushOnce('scripts')
    <style>
        .bonbon-bundle-cats {
            flex: 0 0 auto !important;
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: center !important;
            gap: 0.5rem !important;
            padding: 0.65rem 0 !important;
            max-height: 132px;
            overflow-y: auto;
        }

        .bonbon-bundle-cat-pill {
            flex: 0 0 auto !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            min-height: 36px !important;
            padding: 0.4rem 0.9rem !important;
            font-size: 0.82rem !important;
            line-height: 1.35 !important;
            font-weight: 700 !important;
            border-radius: 9999px !important;
            white-space: nowrap !important;
            border: 1px solid #e4e4e7 !important;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        }

        .bonbon-bundle-cat-pill.is-active {
            background-color: #060C3B !important;
            border-color: #060C3B !important;
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(6, 12, 59, 0.18);
        }

        .bonbon-bundle-cat-pill.is-inactive {
            background-color: #f4f4f5 !important;
            border-color: #e4e4e7 !important;
            color: #060C3B !important;
        }

        .bonbon-bundle-cat-pill.is-inactive:hover {
            background-color: #e4e4e7 !important;
        }
    </style>

    <script
        type="text/x-template"
        id="v-checkout-build-bundle-template"
    >
        <div
            v-if="cart"
            class="min-w-0 max-w-full overflow-hidden rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm max-md:rounded-xl"
        >
            <!-- Section Header -->
            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h3 class="text-base font-bold text-navyBlue">
                        @lang('shop::app.products.view.build-bundle.title')
                    </h3>
                    <p class="text-xs text-zinc-500">
                        @lang('shop::app.products.view.build-bundle.subtitle')
                    </p>
                </div>

                <span
                    v-if="hasActiveBundle && parseFloat(cart?.discount_amount || 0) > 0"
                    class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700"
                >
                    🎉 @lang('shop::app.products.view.build-bundle.you-save') @{{ cart.formatted_discount_amount }}
                </span>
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
                        <div
                            v-for="slotIndex in selectedCount"
                            :key="slotIndex"
                        >
                            <!-- Filled Slot -->
                            <div
                                v-if="slots[slotIndex - 1]"
                                class="flex items-center gap-3 rounded-lg border border-emerald-200 bg-emerald-50/40 p-2"
                            >
                                <img
                                    :src="slots[slotIndex - 1].base_image?.small_image_url"
                                    :alt="slots[slotIndex - 1].name"
                                    class="h-12 w-12 rounded-md object-contain bg-white"
                                />
                                <div class="min-w-0 flex-1">
                                    <p class="text-[11px] font-medium text-zinc-500">
                                        @lang('shop::app.products.view.build-bundle.piece') #@{{ slotIndex }}
                                    </p>
                                    <p class="truncate text-xs font-semibold text-navyBlue">
                                        @{{ slots[slotIndex - 1].name }}
                                    </p>
                                    <p
                                        class="text-xs font-bold text-zinc-700"
                                        v-html="slots[slotIndex - 1].price_html"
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
                                            @lang('shop::app.products.view.build-bundle.choose-piece') (@{{ slotIndex }})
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
                        class="bonbon-bundle-cats border-b border-zinc-100"
                        style="flex: 0 0 auto; display: flex; flex-wrap: wrap; gap: 8px; padding: 10px 0;"
                    >
                        <button
                            type="button"
                            class="bonbon-bundle-cat-pill"
                            :class="selectedCategoryId === null ? 'is-active' : 'is-inactive'"
                            style="flex: 0 0 auto;"
                            @click="selectCategory(null)"
                        >
                            @lang('shop::app.products.view.build-bundle.all-categories')
                        </button>

                        <button
                            v-for="cat in categories"
                            :key="cat.id"
                            type="button"
                            class="bonbon-bundle-cat-pill"
                            :class="selectedCategoryId === cat.id ? 'is-active' : 'is-inactive'"
                            style="flex: 0 0 auto;"
                            @click="selectCategory(cat.id)"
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
        app.component('v-checkout-build-bundle', {
            template: '#v-checkout-build-bundle-template',

            props: ['cart', 'tiers'],

            emits: ['bundle-added'],

            data() {
                return {
                    selectedCount: 1,
                    slots: [],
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
                hasActiveBundle() {
                    return (this.cart?.items || []).some((item) => Boolean(item.mix_bundle_id));
                },

                eligibleUnbundledPieces() {
                    const pieces = [];
                    const items = this.cart?.items || [];

                    for (const item of items) {
                        if (item.mix_bundle_id || item.type !== 'simple' || item.is_under_one_dinar || ! item.product_id) {
                            continue;
                        }

                        const qty = Math.max(0, Math.round(Number(item.quantity || 0)));

                        for (let i = 0; i < qty && pieces.length < 5; i++) {
                            pieces.push({
                                source: 'cart',
                                cart_item_id: item.id,
                                id: item.product_id,
                                name: item.name,
                                price: Number(item.price || 0),
                                price_html: item.formatted_price,
                                base_image: item.base_image,
                            });
                        }

                        if (pieces.length >= 5) {
                            break;
                        }
                    }

                    return pieces;
                },

                hasMorePages() {
                    return this.currentPage < this.lastPage;
                },

                currentDiscountPercent() {
                    return Number(this.tiers[this.selectedCount]?.discount_percent || 0);
                },

                rawTotal() {
                    let total = 0;

                    for (let i = 0; i < this.selectedCount; i++) {
                        const slot = this.slots[i];

                        if (slot) {
                            total += Number(slot.prices?.final?.price ?? slot.price ?? 0);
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

                    for (let i = 0; i < this.selectedCount; i++) {
                        if (! this.slots[i]) {
                            return false;
                        }
                    }

                    return true;
                },
            },

            watch: {
                cart: {
                    deep: true,
                    handler() {
                        if (this.selectedCount <= 1) {
                            return;
                        }

                        const availableCounts = {};

                        for (const piece of this.eligibleUnbundledPieces) {
                            availableCounts[piece.cart_item_id] = (availableCounts[piece.cart_item_id] || 0) + 1;
                        }

                        this.slots = this.slots.map((slot) => {
                            if (! slot || slot.source !== 'cart') {
                                return slot;
                            }

                            const remaining = availableCounts[slot.cart_item_id] || 0;

                            if (remaining <= 0) {
                                return null;
                            }

                            availableCounts[slot.cart_item_id] = remaining - 1;

                            return slot;
                        });
                    },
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

                    if (count <= 1) {
                        return;
                    }

                    const nextSlots = new Array(count).fill(null);
                    const usedCartCounts = {};

                    for (let i = 0; i < count; i++) {
                        const existing = this.slots[i];

                        if (existing) {
                            nextSlots[i] = existing;

                            if (existing.source === 'cart' && existing.cart_item_id) {
                                usedCartCounts[existing.cart_item_id] = (usedCartCounts[existing.cart_item_id] || 0) + 1;
                            }
                        }
                    }

                    const remainingPool = [];

                    for (const piece of this.eligibleUnbundledPieces) {
                        const used = usedCartCounts[piece.cart_item_id] || 0;

                        if (used > 0) {
                            usedCartCounts[piece.cart_item_id] = used - 1;
                            continue;
                        }

                        remainingPool.push({ ...piece });
                    }

                    let poolIndex = 0;

                    for (let i = 0; i < count; i++) {
                        if (! nextSlots[i] && poolIndex < remainingPool.length) {
                            nextSlots[i] = remainingPool[poolIndex++];
                        }
                    }

                    this.slots = nextSlots;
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

                selectCategory(categoryId) {
                    this.selectedCategoryId = categoryId;
                    this.resetAndFetchPickerProducts();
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
                    this.slots[this.activeSlotIndex] = {
                        ...item,
                        source: 'picker',
                        cart_item_id: null,
                    };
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

                    const activeSlots = this.slots.slice(0, this.selectedCount);
                    const productIds = activeSlots.map((slot) => slot.id);
                    const consumeMap = {};

                    for (const slot of activeSlots) {
                        if (slot.source === 'cart' && slot.cart_item_id) {
                            consumeMap[slot.cart_item_id] = (consumeMap[slot.cart_item_id] || 0) + 1;
                        }
                    }

                    const consumeCartItems = Object.entries(consumeMap).map(([cartItemId, quantity]) => ({
                        cart_item_id: Number(cartItemId),
                        quantity,
                    }));

                    const payload = {
                        product_ids: productIds,
                    };

                    if (consumeCartItems.length) {
                        payload.consume_cart_items = consumeCartItems;
                    }

                    this.$axios.post("{{ route('shop.api.checkout.cart.bundle.store') }}", payload)
                        .then((response) => {
                            this.selectedCount = 1;
                            this.slots = [];

                            this.$emitter.emit('update-mini-cart', response.data.data);
                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: response.data.message,
                            });
                            this.$emit('bundle-added');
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
