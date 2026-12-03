@php
    $inventorySources = app(\Webkul\Inventory\Repositories\InventorySourceRepository::class)->findWhere(['status' => 1]);
    $preferredStoreId = (int) config('daftra.store_id', 2);
    $defaultSourceId = $inventorySources->firstWhere('id', $preferredStoreId)?->id
        ?? $inventorySources->first()?->id
        ?? '';
    $maxRefundableShipping = max(0, round((float) ($order->base_shipping_invoiced - $order->base_shipping_refunded - $order->base_shipping_discount_amount), 4));

    $refundableItemsMeta = [];
    $allBlockedByRma = true;

    foreach ($order->items as $orderItem) {
        if ($orderItem->qty_to_refund <= 0) {
            continue;
        }

        $blockedByRma = app('\Webkul\RMA\Helpers\Helper')->canRefundAfterRMA($orderItem->id);
        if (! $blockedByRma) {
            $allBlockedByRma = false;
        }

        $refundableItemsMeta[$orderItem->id] = [
            'max_qty' => (int) $orderItem->qty_to_refund,
            'blocked_by_rma' => (bool) $blockedByRma,
        ];
    }

    if (empty($refundableItemsMeta)) {
        $allBlockedByRma = false;
    }
@endphp

<!-- Refund Vue Component -->
<v-create-refund>
    <div class="transparent-button px-1 py-1.5 hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800">
        <span class="icon-cancel text-2xl"></span>

        @lang('admin::app.sales.orders.view.refund')
    </div>
</v-create-refund>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-create-refund-template"
    >
        <div>
            <div
                class="transparent-button px-1 py-1.5 hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800"
                @click="$refs.refund.open()"
            >
                <span
                    class="icon-cancel text-2xl"
                    role="presentation"
                    tabindex="0"
                >
                </span>

                @lang('admin::app.sales.orders.view.refund')
            </div>

            <!-- Refund Create Drawer -->
            <x-admin::form
                method="POST"
                :action="route('admin.sales.refunds.store', $order->id)"
                ref="refundForm"
            >
                <x-admin::drawer ref="refund">
                    <!-- Drawer Header -->
                    <x-slot:header>
                        <div class="grid h-8 gap-3">
                            <div class="flex items-center justify-between">
                                <p class="text-xl font-medium dark:text-white">
                                    @lang('admin::app.sales.refunds.create.title')
                                </p>

                                <div class="flex gap-x-2.5">
                                    @if (bouncer()->hasPermission('sales.refunds.create'))
                                        <!-- Update Quantity Button -->
                                        <div
                                            class="transparent-button hover:bg-gray-200 dark:hover:bg-gray-800"
                                            @click="updateTotals"
                                        >
                                            @lang('admin::app.sales.refunds.create.update-totals-btn')
                                        </div>

                                        <!-- Refund Submit Button -->
                                        <button
                                            type="submit"
                                            class="primary-button ltr:mr-11 rtl:ml-11"
                                            :disabled="isSubmitDisabled"
                                        >
                                            @lang('admin::app.sales.refunds.create.refund-btn')
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </x-slot>

                    <!-- Drawer Content -->
                    <x-slot:content class="!p-0">
                        <div class="grid p-4 !pt-0">
                            <!-- Quick Actions & Default Warehouse Toolbar -->
                            <div class="flex flex-col gap-3 border-b border-slate-300 py-3 dark:border-gray-800">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-xs font-medium text-gray-600 dark:text-gray-300">
                                        @lang('admin::app.sales.refunds.create.select-item-hint')
                                    </p>

                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            class="secondary-button !px-2.5 !py-1 text-xs"
                                            @click="selectAllItems"
                                        >
                                            @lang('admin::app.sales.refunds.create.select-all-items')
                                        </button>

                                        <button
                                            type="button"
                                            class="transparent-button !px-2.5 !py-1 text-xs hover:bg-gray-200 dark:hover:bg-gray-800"
                                            @click="clearAllItems"
                                        >
                                            @lang('admin::app.sales.refunds.create.clear-selection')
                                        </button>
                                    </div>
                                </div>

                                @if ($inventorySources->count())
                                    <x-admin::form.control-group class="!mb-0">
                                        <x-admin::form.control-group.label>
                                            @lang('admin::app.sales.refunds.create.apply-warehouse-all')
                                        </x-admin::form.control-group.label>

                                        <x-admin::form.control-group.control
                                            type="select"
                                            id="refund[inventory_source_id]"
                                            name="refund[inventory_source_id]"
                                            v-model="refund.inventory_source_id"
                                            @change="applyDefaultWarehouse"
                                            :label="trans('admin::app.sales.refunds.create.apply-warehouse-all')"
                                        >
                                            @foreach ($inventorySources as $inventorySource)
                                                <option
                                                    value="{{ $inventorySource->id }}"
                                                    v-pre
                                                >
                                                    {{ $inventorySource->name }}
                                                </option>
                                            @endforeach
                                        </x-admin::form.control-group.control>

                                        <x-admin::form.control-group.error control-name="refund[inventory_source_id]" />
                                    </x-admin::form.control-group>
                                @endif
                            </div>

                            <div class="grid">
                                <!-- Item Listing -->
                                @foreach ($order->items as $item)
                                    @if ($item->qty_to_refund)
                                        @php
                                            $itemBlockedByRma = $refundableItemsMeta[$item->id]['blocked_by_rma'] ?? false;
                                        @endphp

                                        <div
                                            class="grid gap-3 border-b border-slate-300 py-4 transition dark:border-gray-800"
                                            :class="isItemSelected({{ $item->id }}) ? 'bg-blue-50/30 px-2 rounded dark:bg-gray-800/40' : 'opacity-80'"
                                        >
                                            <div class="flex justify-between gap-2.5">
                                                <div class="flex items-start gap-2.5">
                                                    <!-- Item Checkbox -->
                                                    <div class="pt-1">
                                                        <input
                                                            type="checkbox"
                                                            id="select_refund_item_{{ $item->id }}"
                                                            class="h-4 w-4 cursor-pointer rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                                            :checked="isItemSelected({{ $item->id }})"
                                                            @change="toggleItem({{ $item->id }}, $event.target.checked)"
                                                            @if ($itemBlockedByRma) disabled @endif
                                                        >
                                                    </div>

                                                    @if ($item->product?->base_image_url)
                                                        <img
                                                            class="relative h-[60px] max-h-[60px] w-full max-w-[60px] rounded"
                                                            src="{{ $item->product?->base_image_url }}"
                                                        >
                                                    @else
                                                        <div class="relative h-[60px] max-h-[60px] w-full max-w-[60px] rounded border border-dashed border-gray-300 dark:border-gray-800 dark:mix-blend-exclusion dark:invert">
                                                            <img src="{{ bagisto_asset('images/product-placeholders/front.svg') }}">

                                                            <p class="absolute bottom-1.5 w-full text-center text-[6px] font-semibold text-gray-400">
                                                                @lang('admin::app.sales.invoices.view.product-image')
                                                            </p>
                                                        </div>
                                                    @endif

                                                    <div class="grid place-content-start gap-1.5">
                                                        <label
                                                            for="select_refund_item_{{ $item->id }}"
                                                            class="cursor-pointer break-all text-base font-semibold text-gray-800 dark:text-white"
                                                            v-pre
                                                        >
                                                            {{ $item->name }}
                                                        </label>

                                                        <div class="flex flex-col place-items-start gap-1.5">
                                                            <p class="text-gray-600 dark:text-gray-300">
                                                                @lang('admin::app.sales.refunds.create.amount-per-unit', [
                                                                    'amount' => core()->formatBasePrice($item->base_price),
                                                                    'qty'    => $item->qty_ordered,
                                                                ])
                                                            </p>

                                                            @if (isset($item->additional['attributes']))
                                                                @foreach ($item->additional['attributes'] as $attribute)
                                                                    <p
                                                                        class="text-gray-600 dark:text-gray-300"
                                                                        v-pre
                                                                    >
                                                                        @if (
                                                                            ! isset($attribute['attribute_type'])
                                                                            || $attribute['attribute_type'] !== 'file'
                                                                        )
                                                                            {{ $attribute['attribute_name'] }} : {{ $attribute['option_label'] }}
                                                                        @else
                                                                            {{ $attribute['attribute_name'] }} :

                                                                            <a
                                                                                href="{{ Storage::url($attribute['option_label']) }}"
                                                                                class="text-blue-600 hover:underline"
                                                                                download="{{ File::basename($attribute['option_label']) }}"
                                                                            >
                                                                                {{ File::basename($attribute['option_label']) }}
                                                                            </a>
                                                                        @endif
                                                                    </p>
                                                                @endforeach
                                                            @endif

                                                            <p class="text-gray-600 dark:text-gray-300">
                                                                @lang('admin::app.sales.refunds.create.sku', ['sku' => Webkul\Product\Helpers\ProductType::hasVariants($item->type) ? $item->child->sku : $item->sku])
                                                            </p>

                                                            <p class="text-gray-600 dark:text-gray-300">
                                                                {{ $item->qty_ordered ? trans('admin::app.sales.refunds.create.item-ordered', ['qty_ordered' => $item->qty_ordered]) : '' }}

                                                                {{ $item->qty_invoiced ? trans('admin::app.sales.refunds.create.item-invoice', ['qty_invoiced' => $item->qty_invoiced]) : '' }}

                                                                {{ $item->qty_shipped ? trans('admin::app.sales.refunds.create.item-shipped', ['qty_shipped' => $item->qty_shipped]) : '' }}

                                                                {{ $item->qty_refunded ? trans('admin::app.sales.refunds.create.item-refunded', ['qty_refunded' => $item->qty_refunded]) : '' }}

                                                                {{ $item->qty_canceled ? trans('admin::app.sales.refunds.create.item-canceled', ['qty_canceled' => $item->qty_canceled]) : '' }}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Per-Item Quantity, Per-Item Warehouse & Item Summary -->
                                            <div class="flex flex-wrap items-start justify-between gap-4">
                                                <div class="flex flex-wrap items-start gap-3">
                                                    <!-- Quantity to Refund -->
                                                    <div class="w-[140px]">
                                                        <x-admin::form.control-group.label class="required">
                                                            @lang('admin::app.sales.refunds.create.qty-to-refund')
                                                        </x-admin::form.control-group.label>

                                                        <x-admin::form.control-group class="!mb-0">
                                                            <x-admin::form.control-group.control
                                                                type="text"
                                                                id="refund[items][{{ $item->id }}]"
                                                                name="refund[items][{{ $item->id }}]"
                                                                :rules="'required|numeric|min_value:0|max_value:' . $item->qty_to_refund"
                                                                v-model="refund.items[{{ $item->id }}]"
                                                                @input="onItemQtyInput({{ $item->id }})"
                                                                :disabled="$itemBlockedByRma"
                                                                :label="trans('admin::app.sales.refunds.create.qty-to-refund')"
                                                            />

                                                            <x-admin::form.control-group.error control-name="refund[items][{{ $item->id }}]" />
                                                        </x-admin::form.control-group>
                                                    </div>

                                                    <!-- Per-Item Return Warehouse -->
                                                    @if ($inventorySources->count())
                                                        <div class="min-w-[180px]">
                                                            <x-admin::form.control-group.label class="required">
                                                                @lang('admin::app.sales.refunds.create.item-warehouse')
                                                            </x-admin::form.control-group.label>

                                                            <x-admin::form.control-group class="!mb-0">
                                                                <x-admin::form.control-group.control
                                                                    type="select"
                                                                    id="refund[item_sources][{{ $item->id }}]"
                                                                    name="refund[item_sources][{{ $item->id }}]"
                                                                    v-model="refund.item_sources[{{ $item->id }}]"
                                                                    :disabled="$itemBlockedByRma"
                                                                    :label="trans('admin::app.sales.refunds.create.item-warehouse')"
                                                                >
                                                                    @foreach ($inventorySources as $inventorySource)
                                                                        <option
                                                                            value="{{ $inventorySource->id }}"
                                                                            v-pre
                                                                        >
                                                                            {{ $inventorySource->name }}
                                                                        </option>
                                                                    @endforeach
                                                                </x-admin::form.control-group.control>

                                                                <x-admin::form.control-group.error control-name="refund[item_sources][{{ $item->id }}]" />
                                                            </x-admin::form.control-group>
                                                        </div>
                                                    @endif
                                                </div>

                                                <!-- Item Order Summary -->
                                                <div class="item flex justify-end gap-5">
                                                    <div class="flex flex-col gap-y-1.5">
                                                        <p class="text-gray-600 dark:text-gray-300">
                                                            @lang('admin::app.sales.refunds.create.price')
                                                        </p>

                                                        <p class="text-gray-600 dark:text-gray-300">
                                                            @lang('admin::app.sales.refunds.create.subtotal')
                                                        </p>

                                                        <p class="text-gray-600 dark:text-gray-300">
                                                            @lang('admin::app.sales.refunds.create.tax-amount')
                                                        </p>

                                                        @if ($order->base_discount_amount > 0)
                                                            <p class="text-gray-600 dark:text-gray-300">
                                                                @lang('admin::app.sales.refunds.create.discount-amount')
                                                            </p>
                                                        @endif

                                                        <p class="font-semibold text-gray-600 dark:text-gray-300">
                                                            @lang('admin::app.sales.refunds.create.grand-total')
                                                        </p>
                                                    </div>

                                                    <div class="flex flex-col gap-y-1.5">
                                                        <p class="text-gray-600 dark:text-gray-300">
                                                            {{ core()->formatBasePrice($item->base_price) }}
                                                        </p>

                                                        <p class="text-gray-600 dark:text-gray-300">
                                                            {{ core()->formatBasePrice($item->base_total) }}
                                                        </p>

                                                        <p class="text-gray-600 dark:text-gray-300">
                                                            {{ core()->formatBasePrice($item->base_tax_amount) }}
                                                        </p>

                                                        @if ($order->base_discount_amount > 0)
                                                            <p class="text-gray-600 dark:text-gray-300">
                                                                {{ core()->formatBasePrice($item->base_discount_amount) }}
                                                            </p>
                                                        @endif

                                                        <p class="font-semibold text-gray-600 dark:text-gray-300">
                                                            {{ core()->formatBasePrice($item->base_total + $item->base_tax_amount - $item->base_discount_amount) }}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>

                            <div
                                v-if="totals"
                                class="mt-2.5 grid grid-cols-3 gap-x-5"
                            >
                                <!-- Refund Shipping -->
                                <x-admin::form.control-group>
                                    <x-admin::form.control-group.label class="required">
                                        @lang('admin::app.sales.refunds.create.refund-shipping')
                                    </x-admin::form.control-group.label>

                                    <x-admin::form.control-group.control
                                        type="text"
                                        id="refund[shipping]"
                                        name="refund[shipping]"
                                        v-model="refund.shipping"
                                        @input="scheduleUpdateTotals"
                                        :rules="'required|min_value:0|max_value:' . $maxRefundableShipping"
                                        :label="trans('admin::app.sales.refunds.create.refund-shipping')"
                                    />

                                    <x-admin::form.control-group.error control-name="refund[shipping]" />
                                </x-admin::form.control-group>

                                <!-- Adjustment Refund -->
                                <x-admin::form.control-group>
                                    <x-admin::form.control-group.label class="required">
                                        @lang('admin::app.sales.refunds.create.adjustment-refund')
                                    </x-admin::form.control-group.label>

                                    <x-admin::form.control-group.control
                                        type="text"
                                        id="refund[adjustment_refund]"
                                        name="refund[adjustment_refund]"
                                        v-model="refund.adjustment_refund"
                                        @input="scheduleUpdateTotals"
                                        rules="required|min_value:0"
                                        :label="trans('admin::app.sales.refunds.create.adjustment-refund')"
                                    />

                                    <x-admin::form.control-group.error control-name="refund[adjustment_refund]" />
                                </x-admin::form.control-group>

                                <!-- Adjustment Fee -->
                                <x-admin::form.control-group>
                                    <x-admin::form.control-group.label class="required">
                                        @lang('admin::app.sales.refunds.create.adjustment-fee')
                                    </x-admin::form.control-group.label>

                                    <x-admin::form.control-group.control
                                        type="text"
                                        id="refund[adjustment_fee]"
                                        name="refund[adjustment_fee]"
                                        v-model="refund.adjustment_fee"
                                        @input="scheduleUpdateTotals"
                                        rules="required|min_value:0"
                                        :label="trans('admin::app.sales.refunds.create.adjustment-fee')"
                                    />

                                    <x-admin::form.control-group.error control-name="refund[adjustment_fee]" />
                                </x-admin::form.control-group>
                            </div>

                            <!-- Order Summary -->
                            <div
                                v-if="totals"
                                class="flex w-full justify-end gap-5"
                            >
                                <div class="flex flex-col gap-y-1.5">
                                    <p class="text-gray-600 dark:text-gray-300">
                                        @lang('admin::app.sales.refunds.create.subtotal')
                                    </p>

                                    <p class="text-gray-600 dark:text-gray-300">
                                        @lang('admin::app.sales.refunds.create.discount-amount')
                                    </p>

                                    <p class="text-gray-600 dark:text-gray-300">
                                        @lang('admin::app.sales.refunds.create.tax-amount')
                                    </p>

                                    <p class="font-semibold text-gray-600 dark:text-gray-300">
                                        @lang('admin::app.sales.refunds.create.grand-total')
                                    </p>
                                </div>

                                <div class="flex flex-col gap-y-1.5">
                                    <p class="text-gray-600 dark:text-gray-300">
                                        @{{ totals.subtotal.formatted_price }}
                                    </p>

                                    <p class="text-gray-600 dark:text-gray-300">
                                        @{{ totals.discount.formatted_price }}
                                    </p>

                                    <p class="text-gray-600 dark:text-gray-300">
                                        @{{ totals.tax.formatted_price }}
                                    </p>

                                    <p class="font-semibold text-gray-800 dark:text-white">
                                        @{{ totals.grand_total.formatted_price }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </x-slot>
                </x-admin::drawer>
            </x-admin::form>
        </div>
    </script>

    <script type="module">
        app.component('v-create-refund', {
            template: '#v-create-refund-template',

            data() {
                return {
                    itemMeta: @json($refundableItemsMeta),

                    maxShipping: {{ $maxRefundableShipping }},

                    allBlockedByRma: @json($allBlockedByRma),

                    refund: {
                        items: {},

                        item_sources: {},

                        shipping: 0,

                        adjustment_refund: 0,

                        adjustment_fee: 0,

                        inventory_source_id: "{{ $defaultSourceId }}",
                    },

                    totals: null,

                    debounceTimer: null,
                };
            },

            computed: {
                isSubmitDisabled() {
                    if (this.allBlockedByRma) {
                        return true;
                    }

                    if (! this.totals || ! this.totals.grand_total) {
                        return true;
                    }

                    return parseFloat(this.totals.grand_total.price || 0) <= 0;
                },
            },

            mounted() {
                Object.keys(this.itemMeta).forEach((itemId) => {
                    this.refund.items[itemId] = 0;
                    this.refund.item_sources[itemId] = "{{ $defaultSourceId }}";
                });

                this.updateTotals();
            },

            methods: {
                isItemSelected(itemId) {
                    return parseFloat(this.refund.items[itemId] || 0) > 0;
                },

                toggleItem(itemId, checked) {
                    const meta = this.itemMeta[itemId];

                    if (! meta || meta.blocked_by_rma) {
                        return;
                    }

                    this.refund.items[itemId] = checked ? meta.max_qty : 0;

                    this.scheduleUpdateTotals();
                },

                onItemQtyInput(itemId) {
                    const meta = this.itemMeta[itemId];

                    if (meta) {
                        let val = parseFloat(this.refund.items[itemId]);

                        if (isNaN(val) || val < 0) {
                            this.refund.items[itemId] = 0;
                        } else if (val > meta.max_qty) {
                            this.refund.items[itemId] = meta.max_qty;
                        }
                    }

                    this.scheduleUpdateTotals();
                },

                selectAllItems() {
                    Object.keys(this.itemMeta).forEach((itemId) => {
                        const meta = this.itemMeta[itemId];

                        if (! meta.blocked_by_rma) {
                            this.refund.items[itemId] = meta.max_qty;
                        }
                    });

                    this.refund.shipping = this.maxShipping;

                    this.scheduleUpdateTotals();
                },

                clearAllItems() {
                    Object.keys(this.itemMeta).forEach((itemId) => {
                        this.refund.items[itemId] = 0;
                    });

                    this.refund.shipping = 0;

                    this.scheduleUpdateTotals();
                },

                applyDefaultWarehouse() {
                    const sourceId = this.refund.inventory_source_id;

                    if (! sourceId) {
                        return;
                    }

                    Object.keys(this.itemMeta).forEach((itemId) => {
                        this.refund.item_sources[itemId] = sourceId;
                    });
                },

                scheduleUpdateTotals() {
                    if (this.debounceTimer) {
                        clearTimeout(this.debounceTimer);
                    }

                    this.debounceTimer = setTimeout(() => {
                        this.updateTotals();
                    }, 250);
                },

                updateTotals() {
                    var self = this;

                    this.$axios.post("{{ route('admin.sales.refunds.update_totals', $order->id) }}", this.refund)
                        .then((response) => {
                            this.totals = response.data;
                        })
                        .catch((error) => {
                            if (error.response?.data?.message) {
                                self.$emitter.emit('add-flash', { type: 'warning', message: error.response.data.message });
                            }
                        });
                },
            },
        });
    </script>
@endPushOnce
