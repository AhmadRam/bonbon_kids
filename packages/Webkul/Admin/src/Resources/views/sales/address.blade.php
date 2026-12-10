<div class="flex flex-col">
    <p 
        class="font-semibold leading-6 text-gray-800 dark:text-white"
        v-text="'{{ $address->company_name ?? '' }}'"
    >
    </p>

    <p 
        class="font-semibold leading-6 text-gray-800 dark:text-white"
        v-text="'{{ $address->name }}'"
    >
    </p>

    @if ($address->vat_id)
        <p 
            class="font-semibold leading-6 text-gray-800 dark:text-white"
            v-text="'{{ $address->vat_id }}'"
        >
        </p>
    @endif

    <p 
        class="!leading-6 text-gray-600 dark:text-gray-300"
        v-pre
    >
        @if ($address->address)
            {{ $address->address }}<br>
        @endif

        @if ($address->city)
            {{ $address->city }}<br>
        @endif

        @if ($address->state)
            {{ $address->state }}<br>
        @endif

        {{ core()->country_name($address->country) }} @if ($address->postcode && $address->postcode !== '00000') ({{ $address->postcode }}) @endif<br>

        {{ trans('admin::app.sales.orders.view.contact') }} :
        @if ($address->phone)
            @php
                $waDigits = ltrim(preg_replace('/\D+/', '', (string) $address->phone), '0');
                if (strlen($waDigits) === 8) {
                    $waDigits = '965' . $waDigits;
                }
                $waOrderNumber = ($order ?? ($invoice->order ?? ($shipment->order ?? ($refund->order ?? $address->order))))?->increment_id;
                $waMessage = $waOrderNumber
                    ? "السلام عليكم، أهلاً بك في متجر بون بون. طلبك رقم #{$waOrderNumber} جاهز للإعداد والاستلام."
                    : 'السلام عليكم، أهلاً بك في متجر بون بون. طلبك جاهز للإعداد والاستلام.';
            @endphp
            <a
                href="https://wa.me/{{ $waDigits }}?text={{ rawurlencode($waMessage) }}"
                target="_blank"
                rel="noopener noreferrer"
                dir="ltr"
                class="text-green-600 hover:underline dark:text-green-400"
            >{{ $address->phone }}</a>
        @endif
    </p>
</div>