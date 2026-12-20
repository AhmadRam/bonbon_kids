{!! view_render_event('bagisto.shop.checkout.onepage.payment_methods.before') !!}

<v-payment-methods
    :methods="paymentMethods"
    @processing="stepForward"
    @processed="stepProcessed"
    @payment-selected="paymentSelected"
>
    <x-shop::shimmer.checkout.onepage.payment-method />
</v-payment-methods>

{!! view_render_event('bagisto.shop.checkout.onepage.payment_methods.after') !!}

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-payment-methods-template"
    >
        <div>
            <template v-if="! methods">
                <!-- Payment Method shimmer Effect -->
                <x-shop::shimmer.checkout.onepage.payment-method />
            </template>
    
            <template v-else>
                {!! view_render_event('bagisto.shop.checkout.onepage.payment_method.accordion.before') !!}

                <!-- Payment Methods Card -->
                <div class="min-w-0 max-w-full overflow-hidden rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm max-md:rounded-xl max-md:p-4">
                    <div class="mb-4 border-b border-zinc-100 pb-3">
                        <h2 class="text-xl font-semibold text-navyBlue max-md:text-base">
                            @lang('shop::app.checkout.onepage.payment.payment-method')
                        </h2>
                    </div>

                    <div>
                        <div class="grid grid-cols-2 gap-3 max-sm:grid-cols-1">
                            <div 
                                class="relative cursor-pointer"
                                v-for="(payment, index) in methods"
                            >
                                {!! view_render_event('bagisto.shop.checkout.payment-method.before') !!}

                                <input 
                                    type="radio" 
                                    name="payment[method]" 
                                    :value="payment.payment"
                                    :id="payment.method"
                                    class="peer hidden"
                                    :checked="payment.method == selectedMethod"
                                    @change="store(payment)"
                                >
    
                                <label 
                                    :for="payment.method" 
                                    class="icon-radio-unselect peer-checked:icon-radio-select absolute top-1/2 -translate-y-1/2 cursor-pointer text-2xl text-navyBlue ltr:right-4 rtl:left-4"
                                >
                                </label>

                                <label 
                                    :for="payment.method" 
                                    class="flex w-full cursor-pointer items-center gap-4 rounded-xl border border-zinc-200 p-4 transition peer-checked:border-navyBlue peer-checked:bg-zinc-50 max-sm:gap-3 max-sm:px-3.5 max-sm:py-3 ltr:pr-11 rtl:pl-11"
                                >
                                    {!! view_render_event('bagisto.shop.checkout.onepage.payment-method.image.before') !!}

                                    <img
                                        class="max-h-10 max-w-12 flex-shrink-0 object-contain"
                                        :src="payment.image"
                                        width="48"
                                        height="40"
                                        :alt="payment.method_title"
                                        :title="payment.method_title"
                                    />

                                    {!! view_render_event('bagisto.shop.checkout.onepage.payment-method.image.after') !!}

                                    <div class="min-w-0 flex-1">
                                        {!! view_render_event('bagisto.shop.checkout.onepage.payment-method.title.before') !!}

                                        <p class="text-sm font-semibold text-navyBlue">
                                            @{{ payment.method_title }}
                                        </p>
                                        
                                        {!! view_render_event('bagisto.shop.checkout.onepage.payment-method.title.after') !!}

                                        {!! view_render_event('bagisto.shop.checkout.onepage.payment-method.description.before') !!}

                                        <p class="mt-1 text-xs font-medium text-zinc-500">
                                            @{{ payment.description }}
                                        </p> 

                                        {!! view_render_event('bagisto.shop.checkout.onepage.payment-method.description.after') !!}
    
                                    </div>
                                </label>

                                {!! view_render_event('bagisto.shop.checkout.payment-method.after') !!}

                                <!-- Todo implement the additionalDetails -->
                                {{-- \Webkul\Payment\Payment::getAdditionalDetails($payment['method'] --}}
                            </div>
                        </div>
                    </div>
                </div>

                {!! view_render_event('bagisto.shop.checkout.onepage.payment_method.accordion.after') !!}
            </template>
        </div>
    </script>

    <script type="module">
        app.component('v-payment-methods', {
            template: '#v-payment-methods-template',

            props: {
                methods: {
                    type: Object,
                    required: true,
                    default: () => null,
                },
            },

            data() {
                return {
                    selectedMethod: null,
                };
            },

            emits: ['processing', 'processed', 'payment-selected'],

            watch: {
                methods: {
                    handler(newVal) {
                        if (newVal && newVal.length > 0) {
                            if (! this.selectedMethod) {
                                this.selectedMethod = newVal[0].method;
                                this.$emit('payment-selected', newVal[0]);
                                this.$emit('processing', 'review');
                            }
                        }
                    },
                    deep: true,
                    immediate: true
                }
            },

            methods: {
                store(selectedMethod) {
                    this.selectedMethod = selectedMethod.method;

                    this.$emit('payment-selected', selectedMethod);

                    this.$emit('processing', 'review');

                    let methodCode = typeof selectedMethod === 'object' ? selectedMethod.method : selectedMethod;

                    this.$axios.post("{{ route('shop.checkout.onepage.payment_methods.store') }}", {
                            payment: { method: methodCode }
                        })
                        .then(response => {
                            this.$emit('processed', response.data.cart);
                        })
                        .catch(error => {
                            this.$emit('processing', 'payment');

                            if (error.response?.data?.redirect_url) {
                                window.location.href = error.response.data.redirect_url;
                            }
                        });
                },
            },
        });
    </script>
@endPushOnce
