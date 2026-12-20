<!-- Coupon Vue Component -->
<v-coupon
    :cart="cart"
    @coupon-applied="getCart"
    @coupon-removed="getCart"
>
</v-coupon>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-coupon-template"
    >
        <div class="w-full min-w-0 max-w-full py-1">
            {!! view_render_event('bagisto.shop.checkout.cart.coupon.before') !!}

            <!-- Inline Coupon Form -->
            <form
                v-if="! cart.coupon_code"
                @submit.prevent="applyInlineCoupon"
                class="w-full min-w-0 max-w-full"
            >
                {!! view_render_event('bagisto.shop.checkout.cart.coupon.coupon_form_controls.before') !!}

                <div class="flex w-full min-w-0 max-w-full items-center gap-2 overflow-hidden rounded-xl border border-zinc-200 bg-zinc-50 p-1.5 transition focus-within:border-navyBlue focus-within:bg-white">
                    <span class="flex-shrink-0 px-2 text-base text-zinc-400">🏷️</span>

                    <input
                        type="text"
                        v-model="code"
                        class="w-0 min-w-0 flex-1 bg-transparent px-1 py-1.5 text-sm font-medium text-navyBlue placeholder-zinc-400 focus:outline-none"
                        placeholder="@lang('shop::app.checkout.coupon.enter-your-code')"
                    />

                    <button
                        type="submit"
                        class="flex-shrink-0 rounded-lg bg-navyBlue px-4 py-2 text-xs font-semibold text-white transition hover:opacity-90 disabled:opacity-50"
                        :disabled="isStoring || ! code.trim()"
                    >
                        <span v-if="isStoring">...</span>
                        <span v-else>@lang('shop::app.checkout.coupon.button-title')</span>
                    </button>
                </div>

                <p
                    v-if="errorMessage"
                    class="mt-1.5 text-xs font-medium text-red-600"
                >
                    @{{ errorMessage }}
                </p>

                {!! view_render_event('bagisto.shop.checkout.cart.coupon.coupon_form_controls.after') !!}
            </form>

            <!-- Applied Coupon Pill -->
            <div
                v-else
                class="flex w-full items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5"
            >
                <div class="flex items-center gap-2 text-sm">
                    <span>🏷️</span>
                    <span class="text-emerald-800">@lang('shop::app.checkout.coupon.applied'):</span>
                    <span class="font-bold text-emerald-900">@{{ cart.coupon_code }}</span>
                </div>

                <button
                    type="button"
                    class="flex h-7 w-7 items-center justify-center rounded-full text-emerald-700 transition hover:bg-emerald-100"
                    title="@lang('shop::app.checkout.coupon.remove')"
                    @click="destroyCoupon"
                >
                    <span class="icon-cancel text-lg"></span>
                </button>
            </div>

            {!! view_render_event('bagisto.shop.checkout.cart.coupon.after') !!}
        </div>
    </script>

    <script type="module">
        app.component('v-coupon', {
            template: '#v-coupon-template',

            props: ['cart'],

            data() {
                return {
                    code: '',
                    isStoring: false,
                    errorMessage: '',
                };
            },

            methods: {
                applyInlineCoupon() {
                    const trimmed = this.code.trim();

                    if (! trimmed || this.isStoring) {
                        return;
                    }

                    this.isStoring = true;
                    this.errorMessage = '';

                    this.$axios.post("{{ route('shop.api.checkout.cart.coupon.apply') }}", {
                        code: trimmed,
                    })
                        .then((response) => {
                            this.isStoring = false;
                            this.code = '';
                            this.errorMessage = '';

                            this.$emit('coupon-applied');
                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: response.data.message,
                            });
                        })
                        .catch((error) => {
                            this.isStoring = false;
                            const msg = error.response?.data?.message || "@lang('shop::app.checkout.coupon.apply-issue')";
                            this.errorMessage = msg;

                            if ([400, 422].includes(error.response?.status)) {
                                this.$emitter.emit('add-flash', { type: 'warning', message: msg });
                                return;
                            }

                            this.$emitter.emit('add-flash', { type: 'error', message: msg });
                        });
                },

                destroyCoupon() {
                    this.$axios.delete("{{ route('shop.api.checkout.cart.coupon.remove') }}", {
                        '_token': "{{ csrf_token() }}",
                    })
                        .then((response) => {
                            this.errorMessage = '';
                            this.$emit('coupon-removed');
                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: response.data.message,
                            });
                        })
                        .catch((error) => console.log(error));
                },
            },
        });
    </script>
@endPushOnce
