<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.sales.orders.edit.title', ['order_id' => $order->increment_id])
    </x-slot>

    @php
        $storeId = (int) config('daftra.store_id', 2);
        $displayAddress = $order->shipping_address ?? $order->billing_address;
        $paymentMethodCode = (string) ($order->payment->method ?? '');
        $paymentMethodTitle = core()->getConfigData('sales.payment_methods.' . $paymentMethodCode . '.title') ?? $paymentMethodCode;
        $isPaidOnline = in_array($paymentMethodCode, ['upayments', 'upayments_knet', 'upayments_cc', 'paypal_standard', 'paypal_smart_button', 'stripe', 'razorpay', 'payu'], true)
            || str_starts_with($paymentMethodCode, 'upayments');

        $initialItems = $order->items->map(function ($orderItem) use ($storeId) {
            $product = ($orderItem->type === 'configurable' && $orderItem->child?->product)
                ? $orderItem->child->product
                : $orderItem->product;

            $stockQty = 0;
            if ($product) {
                $sharqInv = $product->inventories
                    ->where('inventory_source_id', $storeId)
                    ->where('vendor_id', 0)
                    ->first();

                $stockQty = $sharqInv
                    ? (int) $sharqInv->qty
                    : (int) $product->inventories->sum('qty');
            }

            return [
                'order_item_id' => $orderItem->id,
                'product_id' => (int) ($product?->id ?? $orderItem->product_id),
                'sku' => (string) ($orderItem->child?->sku ?: $orderItem->sku),
                'name' => (string) $orderItem->name,
                'qty' => (int) $orderItem->qty_ordered,
                'price' => round((float) $orderItem->base_price, 3),
                'discount_amount' => round((float) $orderItem->base_discount_amount, 3),
                'tax_amount' => round((float) $orderItem->base_tax_amount, 3),
                'stock_qty' => $stockQty,
                'image_url' => $product?->base_image_url ?: bagisto_asset('images/product-placeholders/front.svg'),
            ];
        })->values();

        $daftraConfigured = ! empty(config('daftra.api_key')) || ! empty(config('daftra.client_secret'));

        $editorConfig = [
            'items' => $initialItems,
            'shipping_amount' => round((float) $order->base_shipping_amount, 3),
            'phone' => (string) ($displayAddress?->phone ?? ''),
            'previous_grand_total' => round((float) $order->base_grand_total, 3),
            'has_daftra_invoice' => ! empty($order->daftra_invoice_id),
            'daftra_configured' => $daftraConfigured,
            'daftra_invoice_id' => $order->daftra_invoice_id,
            'currency_symbol' => core()->currencySymbol($order->base_currency_code ?: core()->getBaseCurrencyCode()),
            'search_url' => route('admin.sales.invoices.search_products'),
            'placeholder_image' => bagisto_asset('images/product-placeholders/front.svg'),
        ];
    @endphp

    <div class="grid">
        <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
            <p class="text-xl font-bold leading-6 text-gray-800 dark:text-white">
                @lang('admin::app.sales.orders.edit.title', ['order_id' => $order->increment_id])

                <span class="label-{{ $order->status }} mx-1.5 text-sm">
                    @lang("admin::app.sales.orders.view.$order->status")
                </span>

                @if ($order->daftra_invoice_id)
                    <span class="label-active mx-1 text-xs">
                        @lang('admin::app.sales.invoices.edit.daftra-synced-badge', ['id' => $order->daftra_invoice_id])
                    </span>
                @elseif ($daftraConfigured)
                    <span class="label-pending mx-1 text-xs">
                        @lang('admin::app.sales.invoices.edit.daftra-not-synced-badge')
                    </span>
                @endif
            </p>

            <div class="flex items-center gap-x-2.5">
                <a
                    href="{{ route('admin.sales.orders.view', $order->id) }}"
                    class="transparent-button hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800"
                >
                    @lang('admin::app.sales.invoices.edit.back-btn')
                </a>
            </div>
        </div>
    </div>

    @if ($errors->any())
        <div class="mt-4 rounded border border-red-300 bg-red-50 p-3 text-sm text-red-700">
            <ul class="list-disc px-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($isPaidOnline)
        <div
            class="mt-4 rounded border p-3 text-sm"
            style="background-color: #fffbeb; border-color: #f59e0b; color: #92400e;"
        >
            @lang('admin::app.sales.invoices.edit.paid-order-warning', ['method' => $paymentMethodTitle])
        </div>
    @endif

    <v-order-editor></v-order-editor>

    @pushOnce('scripts')
        <script type="text/x-template" id="v-order-editor-template">
            <form
                ref="editForm"
                method="POST"
                action="{{ route('admin.sales.orders.update', $order->id) }}"
                class="mt-4 flex gap-2.5 max-xl:flex-wrap"
            >
                @csrf
                @method('PUT')

                <input type="hidden" name="create_invoice" :value="createInvoice ? 1 : 0">
                <input type="hidden" name="save_and_print" :value="saveAndPrint ? 1 : 0">
                <input type="hidden" name="sync_daftra" :value="syncDaftra ? 1 : 0">

                <!-- Items Section -->
                <div class="flex flex-1 flex-col gap-4 max-xl:flex-auto">
                    <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900">
                        <div class="mb-4 flex items-center justify-between gap-2.5">
                            <p class="text-base font-semibold text-gray-800 dark:text-white">
                                @lang('admin::app.sales.invoices.edit.items-title') (@{{ items.length }})
                            </p>

                            <button
                                type="button"
                                class="secondary-button"
                                @click="openSearchModal(null)"
                            >
                                + @lang('admin::app.sales.invoices.edit.add-item')
                            </button>
                        </div>

                        <div style="overflow-x: auto;">
                            <table class="w-full" style="border-collapse: collapse; min-width: 680px;">
                                <thead>
                                    <tr class="border-b dark:border-gray-800" style="background: #f8fafc;">
                                        <th class="p-2.5 text-start text-xs font-semibold text-gray-600 dark:text-gray-300" style="width: 34%;">
                                            @lang('admin::app.sales.invoices.edit.product-name')
                                        </th>
                                        <th class="p-2.5 text-center text-xs font-semibold text-gray-600 dark:text-gray-300" style="width: 11%;">
                                            @lang('admin::app.sales.invoices.edit.qty')
                                        </th>
                                        <th class="p-2.5 text-center text-xs font-semibold text-gray-600 dark:text-gray-300" style="width: 15%;">
                                            @lang('admin::app.sales.invoices.edit.price')
                                        </th>
                                        <th class="p-2.5 text-center text-xs font-semibold text-gray-600 dark:text-gray-300" style="width: 14%;">
                                            @lang('admin::app.sales.invoices.edit.discount')
                                        </th>
                                        <th class="p-2.5 text-center text-xs font-semibold text-gray-600 dark:text-gray-300" style="width: 13%;">
                                            @lang('admin::app.sales.invoices.edit.row-total')
                                        </th>
                                        <th class="p-2.5 text-center text-xs font-semibold text-gray-600 dark:text-gray-300" style="width: 13%;">
                                            @lang('admin::app.sales.invoices.edit.actions')
                                        </th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <tr
                                        v-for="(item, index) in items"
                                        :key="index"
                                        class="border-b dark:border-gray-800"
                                    >
                                        <td class="p-2.5" style="vertical-align: top;">
                                            <input type="hidden" :name="`items[${index}][order_item_id]`" :value="item.order_item_id || ''">
                                            <input type="hidden" :name="`items[${index}][product_id]`" :value="item.product_id">
                                            <input type="hidden" :name="`items[${index}][tax_amount]`" :value="item.tax_amount">

                                            <div class="flex items-start gap-2.5">
                                                <img
                                                    :src="item.image_url || placeholderImage"
                                                    alt=""
                                                    class="rounded border"
                                                    style="width: 48px; height: 48px; object-fit: cover; flex-shrink: 0;"
                                                >

                                                <div class="grid gap-1">
                                                    <span class="text-sm font-semibold text-gray-800 dark:text-white">
                                                        @{{ item.name }}
                                                    </span>

                                                    <span class="text-xs text-gray-600 dark:text-gray-300">
                                                        @lang('admin::app.sales.invoices.edit.sku'): <strong>@{{ item.sku }}</strong>
                                                    </span>

                                                    <span
                                                        class="text-xs"
                                                        :style="{ color: item.stock_qty > 0 ? '#15803d' : '#b91c1c' }"
                                                    >
                                                        @lang('admin::app.sales.invoices.edit.stock'): @{{ item.stock_qty }}
                                                    </span>
                                                </div>
                                            </div>
                                        </td>

                                        <td class="p-2.5 text-center" style="vertical-align: middle;">
                                            <input
                                                type="number"
                                                min="1"
                                                step="1"
                                                required
                                                :name="`items[${index}][qty]`"
                                                v-model.number="item.qty"
                                                class="w-full rounded border px-2 py-1.5 text-center text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                                            >
                                        </td>

                                        <td class="p-2.5 text-center" style="vertical-align: middle;">
                                            <input
                                                type="number"
                                                min="0"
                                                step="0.001"
                                                required
                                                :name="`items[${index}][price]`"
                                                v-model.number="item.price"
                                                class="w-full rounded border px-2 py-1.5 text-center text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                                            >
                                        </td>

                                        <td class="p-2.5 text-center" style="vertical-align: middle;">
                                            <input
                                                type="number"
                                                min="0"
                                                step="0.001"
                                                :name="`items[${index}][discount_amount]`"
                                                v-model.number="item.discount_amount"
                                                class="w-full rounded border px-2 py-1.5 text-center text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                                            >
                                        </td>

                                        <td class="p-2.5 text-center text-sm font-semibold text-gray-800 dark:text-white" style="vertical-align: middle; white-space: nowrap;">
                                            @{{ formatMoney(rowNetTotal(item)) }}
                                        </td>

                                        <td class="p-2.5 text-center" style="vertical-align: middle;">
                                            <div class="flex flex-col items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    class="rounded px-2.5 py-1 text-xs font-semibold text-white"
                                                    style="background-color: #2563eb; cursor: pointer;"
                                                    @click="openSearchModal(index)"
                                                >
                                                    @lang('admin::app.sales.invoices.edit.replace-item')
                                                </button>

                                                <button
                                                    type="button"
                                                    class="rounded px-2.5 py-1 text-xs font-semibold"
                                                    :style="{
                                                        backgroundColor: items.length <= 1 ? '#e5e7eb' : '#fee2e2',
                                                        color: items.length <= 1 ? '#9ca3af' : '#b91c1c',
                                                        cursor: items.length <= 1 ? 'not-allowed' : 'pointer'
                                                    }"
                                                    :disabled="items.length <= 1"
                                                    @click="removeItem(index)"
                                                >
                                                    @lang('admin::app.sales.invoices.edit.remove-item')
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Delivery, Phone, Note & Daftra Options -->
                    <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900">
                        <p class="mb-4 text-base font-semibold text-gray-800 dark:text-white">
                            @lang('admin::app.sales.invoices.edit.settings-title')
                        </p>

                        <div class="grid gap-4" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));">
                            <div>
                                <div class="mb-1.5 flex items-center justify-between gap-2">
                                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
                                        @lang('admin::app.sales.invoices.edit.shipping-amount')
                                    </label>

                                    <button
                                        type="button"
                                        class="text-xs font-semibold text-blue-600 hover:underline"
                                        style="cursor: pointer;"
                                        @click="shippingAmount = 0"
                                    >
                                        @lang('admin::app.sales.orders.edit.free-shipping-btn')
                                    </button>
                                </div>

                                <input
                                    type="number"
                                    name="shipping_amount"
                                    min="0"
                                    step="0.001"
                                    required
                                    v-model.number="shippingAmount"
                                    class="w-full rounded border px-3 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                                >
                            </div>

                            <div>
                                <label class="mb-1.5 flex items-center justify-between text-xs font-semibold text-gray-700 dark:text-gray-300">
                                    <span>@lang('admin::app.sales.invoices.edit.customer-phone')</span>

                                    <a
                                        v-if="phone"
                                        :href="'https://wa.me/' + ((d => d.length === 8 ? '965' + d : d)(String(phone).replace(/\D+/g, '').replace(/^0+/, ''))) + '?text=' + encodeURIComponent('السلام عليكم، أهلاً بك في متجر بون بون. طلبك رقم #{{ $order->increment_id }} جاهز للإعداد والاستلام.')"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        dir="ltr"
                                        class="font-normal text-green-600 hover:underline dark:text-green-400"
                                    >
                                        @{{ phone }}
                                    </a>
                                </label>

                                <input
                                    type="text"
                                    name="phone"
                                    dir="ltr"
                                    v-model="phone"
                                    class="w-full rounded border px-3 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                                >
                            </div>
                        </div>

                        <div class="mt-4">
                            <label class="mb-1.5 block text-xs font-semibold text-gray-700 dark:text-gray-300">
                                @lang('admin::app.sales.invoices.edit.edit-note')
                            </label>

                            <textarea
                                name="note"
                                rows="2"
                                v-model="note"
                                placeholder="@lang('admin::app.sales.invoices.edit.edit-note-placeholder')"
                                class="w-full rounded border px-3 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                            ></textarea>
                        </div>

                        <div v-if="daftraConfigured" class="mt-4 flex items-center gap-2">
                            <input
                                id="sync_daftra_checkbox"
                                type="checkbox"
                                v-model="syncDaftra"
                                style="width: 16px; height: 16px; cursor: pointer;"
                            >
                            <label for="sync_daftra_checkbox" class="text-sm font-medium text-gray-800 dark:text-gray-200" style="cursor: pointer;">
                                <template v-if="hasDaftraInvoice">
                                    @lang('admin::app.sales.invoices.edit.sync-daftra')
                                </template>
                                <template v-else>
                                    @lang('admin::app.sales.invoices.edit.create-daftra-on-save')
                                </template>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Summary Sidebar -->
                <div class="flex w-[360px] max-w-full flex-col gap-4 max-sm:w-full">
                    <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900">
                        <p class="mb-4 text-base font-semibold text-gray-800 dark:text-white">
                            @lang('admin::app.sales.invoices.edit.summary-title')
                        </p>

                        <div class="grid gap-2.5 text-sm">
                            <div class="flex items-center justify-between text-gray-600 dark:text-gray-300">
                                <span>@lang('admin::app.sales.invoices.edit.order-id')</span>
                                <span class="font-semibold text-blue-600">#{{ $order->increment_id }}</span>
                            </div>

                            <div class="flex items-center justify-between text-gray-600 dark:text-gray-300">
                                <span>@lang('admin::app.sales.invoices.edit.payment-method')</span>
                                <span class="font-semibold text-gray-800 dark:text-white">{{ $paymentMethodTitle }}</span>
                            </div>

                            <span class="my-1 block w-full border-b dark:border-gray-800"></span>

                            <div class="flex items-center justify-between text-gray-600 dark:text-gray-300">
                                <span>@lang('admin::app.sales.invoices.edit.subtotal')</span>
                                <span>@{{ formatMoney(subTotal) }}</span>
                            </div>

                            <div class="flex items-center justify-between text-gray-600 dark:text-gray-300">
                                <span>@lang('admin::app.sales.invoices.edit.shipping-amount')</span>
                                <span>@{{ formatMoney(safeNum(shippingAmount)) }}</span>
                            </div>

                            <div v-if="totalTax > 0" class="flex items-center justify-between text-gray-600 dark:text-gray-300">
                                <span>@lang('admin::app.sales.invoices.edit.tax')</span>
                                <span>@{{ formatMoney(totalTax) }}</span>
                            </div>

                            <div v-if="totalDiscount > 0" class="flex items-center justify-between text-gray-600 dark:text-gray-300">
                                <span>@lang('admin::app.sales.invoices.edit.discount')</span>
                                <span>-@{{ formatMoney(totalDiscount) }}</span>
                            </div>

                            <span class="my-1 block w-full border-b dark:border-gray-800"></span>

                            <div class="flex items-center justify-between text-gray-600 dark:text-gray-300">
                                <span>@lang('admin::app.sales.invoices.edit.previous-total')</span>
                                <span>@{{ formatMoney(previousGrandTotal) }}</span>
                            </div>

                            <div class="flex items-center justify-between text-base font-bold text-gray-800 dark:text-white">
                                <span>@lang('admin::app.sales.invoices.edit.new-total')</span>
                                <span style="color: #0041FF;">@{{ formatMoney(newGrandTotal) }}</span>
                            </div>

                            <div
                                v-if="Math.abs(difference) >= 0.001"
                                class="flex items-center justify-between rounded px-2.5 py-1.5 text-sm font-semibold"
                                :style="{
                                    backgroundColor: difference > 0 ? '#eff6ff' : '#fef2f2',
                                    color: difference > 0 ? '#1d4ed8' : '#b91c1c'
                                }"
                            >
                                <span>@lang('admin::app.sales.invoices.edit.difference')</span>
                                <span dir="ltr">@{{ (difference > 0 ? '+' : '') + formatMoney(difference) }}</span>
                            </div>
                        </div>

                        <div class="mt-5 flex flex-col gap-2.5">
                            <button
                                type="button"
                                class="primary-button w-full justify-center"
                                @click="submitForm(false, false)"
                            >
                                @lang('admin::app.sales.orders.edit.save-btn')
                            </button>

                            @if (bouncer()->hasPermission('sales.invoices.create'))
                                <button
                                    type="button"
                                    class="secondary-button w-full justify-center"
                                    @click="submitForm(true, false)"
                                >
                                    @lang('admin::app.sales.orders.edit.save-and-invoice-btn')
                                </button>

                                <button
                                    type="button"
                                    class="secondary-button w-full justify-center"
                                    @click="submitForm(true, true)"
                                >
                                    @lang('admin::app.sales.orders.edit.save-invoice-print-btn')
                                </button>
                            @endif

                            <a
                                href="{{ route('admin.sales.orders.view', $order->id) }}"
                                class="transparent-button w-full justify-center text-center hover:bg-gray-200 dark:text-white dark:hover:bg-gray-800"
                            >
                                @lang('admin::app.sales.invoices.edit.cancel-btn')
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Product Search Modal -->
                <div
                    v-if="showProductModal"
                    style="position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 16px;"
                    @click.self="closeSearchModal"
                >
                    <div
                        class="box-shadow rounded bg-white p-4 dark:bg-gray-900"
                        style="width: 100%; max-width: 640px; max-height: 85vh; display: flex; flex-direction: column;"
                    >
                        <div class="mb-3 flex items-center justify-between border-b pb-3 dark:border-gray-800">
                            <p class="text-base font-bold text-gray-800 dark:text-white">
                                @lang('admin::app.sales.invoices.edit.search-title')
                            </p>

                            <button
                                type="button"
                                class="text-xl font-bold text-gray-500 hover:text-gray-800"
                                style="cursor: pointer;"
                                @click="closeSearchModal"
                            >
                                &times;
                            </button>
                        </div>

                        <input
                            ref="searchInput"
                            type="text"
                            v-model="searchQuery"
                            placeholder="@lang('admin::app.sales.invoices.edit.search-placeholder')"
                            class="mb-3 w-full rounded border px-3 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                            @input="onSearchInput"
                        >

                        <div style="overflow-y: auto; max-height: 55vh;">
                            <p v-if="isSearching" class="p-4 text-center text-sm text-gray-500">
                                @lang('admin::app.sales.invoices.edit.searching')
                            </p>

                            <p v-else-if="searchQuery.trim().length < 2" class="p-4 text-center text-sm text-gray-500">
                                @lang('admin::app.sales.invoices.edit.type-to-search')
                            </p>

                            <p v-else-if="searchResults.length === 0" class="p-4 text-center text-sm text-gray-500">
                                @lang('admin::app.sales.invoices.edit.no-products-found')
                            </p>

                            <div v-else class="grid gap-2">
                                <div
                                    v-for="product in searchResults"
                                    :key="product.id"
                                    class="flex items-center justify-between gap-3 rounded border p-2.5 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800"
                                    style="cursor: pointer;"
                                    @click="selectProduct(product)"
                                >
                                    <div class="flex items-center gap-2.5">
                                        <img
                                            :src="product.image_url || placeholderImage"
                                            alt=""
                                            class="rounded border"
                                            style="width: 44px; height: 44px; object-fit: cover; flex-shrink: 0;"
                                        >

                                        <div class="grid gap-0.5">
                                            <span class="text-sm font-semibold text-gray-800 dark:text-white">
                                                @{{ product.name }}
                                            </span>
                                            <span class="text-xs text-gray-600 dark:text-gray-300">
                                                SKU: <strong>@{{ product.sku }}</strong>
                                                &nbsp;|&nbsp;
                                                <span :style="{ color: product.stock_qty > 0 ? '#15803d' : '#b91c1c' }">
                                                    @lang('admin::app.sales.invoices.edit.stock'): @{{ product.stock_qty }}
                                                </span>
                                            </span>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2.5">
                                        <span class="text-sm font-bold text-gray-800 dark:text-white" style="white-space: nowrap;">
                                            @{{ product.formatted_price }}
                                        </span>

                                        <span class="primary-button px-2.5 py-1 text-xs">
                                            @{{ replaceTargetIndex !== null ? @json(trans('admin::app.sales.invoices.edit.replace-item')) : @json(trans('admin::app.sales.invoices.edit.add-item')) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </script>

        <script type="module">
            const orderEditorConfig = @json($editorConfig);

            app.component('v-order-editor', {
                template: '#v-order-editor-template',

                data() {
                    return {
                        items: orderEditorConfig.items.map(item => ({ ...item })),
                        shippingAmount: Number(orderEditorConfig.shipping_amount || 0),
                        phone: orderEditorConfig.phone || '',
                        note: '',
                        previousGrandTotal: Number(orderEditorConfig.previous_grand_total || 0),
                        hasDaftraInvoice: Boolean(orderEditorConfig.has_daftra_invoice),
                        daftraConfigured: Boolean(orderEditorConfig.daftra_configured),
                        syncDaftra: Boolean(orderEditorConfig.has_daftra_invoice),
                        currencySymbol: orderEditorConfig.currency_symbol || '',
                        searchUrl: orderEditorConfig.search_url,
                        placeholderImage: orderEditorConfig.placeholder_image,
                        createInvoice: false,
                        saveAndPrint: false,
                        showProductModal: false,
                        replaceTargetIndex: null,
                        searchQuery: '',
                        searchResults: [],
                        isSearching: false,
                        searchTimer: null,
                    };
                },

                computed: {
                    subTotal() {
                        return this.items.reduce((sum, item) => {
                            return sum + (this.safeNum(item.price) * this.safeQty(item.qty));
                        }, 0);
                    },

                    totalDiscount() {
                        return this.items.reduce((sum, item) => {
                            return sum + this.safeNum(item.discount_amount);
                        }, 0);
                    },

                    totalTax() {
                        return this.items.reduce((sum, item) => {
                            return sum + this.safeNum(item.tax_amount);
                        }, 0);
                    },

                    newGrandTotal() {
                        return this.subTotal + this.totalTax + this.safeNum(this.shippingAmount) - this.totalDiscount;
                    },

                    difference() {
                        return this.newGrandTotal - this.previousGrandTotal;
                    },
                },

                methods: {
                    safeNum(val) {
                        const num = Number(val);
                        return Number.isFinite(num) && num >= 0 ? num : 0;
                    },

                    safeQty(val) {
                        const qty = parseInt(val, 10);
                        return Number.isFinite(qty) && qty >= 1 ? qty : 1;
                    },

                    rowNetTotal(item) {
                        return (this.safeNum(item.price) * this.safeQty(item.qty))
                            + this.safeNum(item.tax_amount)
                            - this.safeNum(item.discount_amount);
                    },

                    formatMoney(amount) {
                        const val = Number(amount || 0).toFixed(3);
                        return this.currencySymbol ? `${val} ${this.currencySymbol}` : val;
                    },

                    openSearchModal(index) {
                        this.replaceTargetIndex = index;
                        this.searchQuery = '';
                        this.searchResults = [];
                        this.showProductModal = true;

                        this.$nextTick(() => {
                            if (this.$refs.searchInput) {
                                this.$refs.searchInput.focus();
                            }
                        });
                    },

                    closeSearchModal() {
                        this.showProductModal = false;
                        this.replaceTargetIndex = null;
                    },

                    onSearchInput() {
                        if (this.searchTimer) {
                            clearTimeout(this.searchTimer);
                        }

                        const q = this.searchQuery.trim();

                        if (q.length < 2) {
                            this.searchResults = [];
                            this.isSearching = false;
                            return;
                        }

                        this.isSearching = true;

                        this.searchTimer = setTimeout(() => {
                            this.$axios.get(this.searchUrl, { params: { query: q } })
                                .then((response) => {
                                    this.searchResults = response.data.data || [];
                                })
                                .catch(() => {
                                    this.searchResults = [];
                                })
                                .finally(() => {
                                    this.isSearching = false;
                                });
                        }, 250);
                    },

                    selectProduct(product) {
                        if (this.replaceTargetIndex !== null) {
                            const existing = this.items[this.replaceTargetIndex];

                            this.items.splice(this.replaceTargetIndex, 1, {
                                order_item_id: existing.order_item_id,
                                product_id: product.id,
                                sku: product.sku,
                                name: product.name,
                                qty: this.safeQty(existing.qty),
                                price: Number(product.price || 0),
                                discount_amount: 0,
                                tax_amount: 0,
                                stock_qty: Number(product.stock_qty || 0),
                                image_url: product.image_url || this.placeholderImage,
                            });
                        } else {
                            const matchIndex = this.items.findIndex(
                                row => Number(row.product_id) === Number(product.id)
                            );

                            if (matchIndex !== -1) {
                                this.items[matchIndex].qty = this.safeQty(this.items[matchIndex].qty) + 1;
                            } else {
                                this.items.push({
                                    order_item_id: null,
                                    product_id: product.id,
                                    sku: product.sku,
                                    name: product.name,
                                    qty: 1,
                                    price: Number(product.price || 0),
                                    discount_amount: 0,
                                    tax_amount: 0,
                                    stock_qty: Number(product.stock_qty || 0),
                                    image_url: product.image_url || this.placeholderImage,
                                });
                            }
                        }

                        this.closeSearchModal();
                    },

                    removeItem(index) {
                        if (this.items.length <= 1) {
                            return;
                        }

                        this.items.splice(index, 1);
                    },

                    submitForm(withInvoice, andPrint) {
                        if (this.items.length < 1) {
                            return;
                        }

                        this.createInvoice = Boolean(withInvoice);
                        this.saveAndPrint = Boolean(andPrint);

                        this.$nextTick(() => {
                            this.$refs.editForm.submit();
                        });
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
