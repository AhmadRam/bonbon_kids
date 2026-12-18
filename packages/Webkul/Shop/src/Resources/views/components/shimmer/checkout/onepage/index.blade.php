<div class="mx-auto grid w-full max-w-[720px] grid-cols-1 gap-5 pb-28">
    <!-- Billing Address Shimmer -->
    <div class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm max-md:rounded-xl max-md:p-4">
        <div class="mb-4 flex items-center justify-between border-b border-zinc-100 pb-3">
            <h2 class="shimmer h-7 w-[180px]"></h2>
        </div>

        <x-shop::shimmer.checkout.onepage.address />
    </div>

    <!-- Payment Method Shimmer -->
    <x-shop::shimmer.checkout.onepage.payment-method />

    <!-- Cart Summary Shimmer -->
    <x-shop::shimmer.checkout.onepage.cart-summary />
</div>
