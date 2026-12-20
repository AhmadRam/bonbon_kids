{!! view_render_event('bagisto.shop.checkout.onepage.address.before') !!}

<!-- Address Card -->
<div class="min-w-0 max-w-full overflow-hidden rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm max-md:rounded-xl max-md:p-4">
    <div class="mb-4 border-b border-zinc-100 pb-3">
        <h2 class="text-xl font-semibold text-navyBlue max-md:text-base">
            @lang('shop::app.checkout.onepage.address.title')
        </h2>
    </div>

    <div>
        <!-- If the customer is guest -->
        <template v-if="cart.is_guest">
            @include('shop::checkout.onepage.address.guest')
        </template>

        <!-- If the customer is logged in -->
        <template v-else>
            @include('shop::checkout.onepage.address.customer')
        </template>
    </div>
</div>

{!! view_render_event('bagisto.shop.checkout.onepage.address.after') !!}
