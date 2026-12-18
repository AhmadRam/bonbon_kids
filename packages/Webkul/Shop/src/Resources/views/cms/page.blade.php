@php
    $layout = $page->layout ?: 'default';
    $isLanding = in_array($layout, ['landing', 'landing-blank'], true);
    $isBlankLanding = $layout === 'landing-blank';

    $rawContent = (string) ($page->html_content ?? '');
    $extractedStyles = [];
    $extractedScripts = [];

    if ($isLanding && $rawContent !== '') {
        // Extract <style> blocks and stylesheet <link> tags so Vue 3 mount on #app does not strip them
        $rawContent = preg_replace_callback(
            '/<style\b[^>]*>[\s\S]*?<\/style>/i',
            function ($matches) use (&$extractedStyles) {
                $extractedStyles[] = $matches[0];

                return '';
            },
            $rawContent
        );

        $rawContent = preg_replace_callback(
            '/<link\b[^>]*rel=["\']stylesheet["\'][^>]*>/i',
            function ($matches) use (&$extractedStyles) {
                $extractedStyles[] = $matches[0];

                return '';
            },
            $rawContent
        );

        // Extract <script> blocks so Vue 3 mount on #app does not strip them
        $rawContent = preg_replace_callback(
            '/<script\b[^>]*>[\s\S]*?<\/script>/i',
            function ($matches) use (&$extractedScripts) {
                $extractedScripts[] = $matches[0];

                return '';
            },
            $rawContent
        );
    }
@endphp

<!-- SEO Meta Content -->
@push('meta')
    <meta name="title" content="{{ $page->meta_title }}" />

    <meta name="description" content="{{ $page->meta_description }}" />

    <meta name="keywords" content="{{ $page->meta_keywords }}" />
@endPush

@if ($isLanding && ! empty($extractedStyles))
    @push('styles')
        {!! implode("\n", $extractedStyles) !!}
    @endPush
@endif

<!-- Page Layout -->
<x-shop::layouts
    :has-header="! $isBlankLanding"
    :has-feature="! $isBlankLanding"
    :has-footer="! $isBlankLanding"
>
    <!-- Page Title -->
    <x-slot:title>
        {{ $page->meta_title ?: $page->page_title }}
    </x-slot>

    <!-- Page Content -->
    @if ($isLanding)
        <div class="bonbon-landing-page w-full" v-pre>
            {!! $rawContent !!}
        </div>
    @else
        <div class="container mt-8 px-[60px] max-lg:px-8">
            {!! $page->html_content !!}
        </div>
    @endif
</x-shop::layouts>

@if ($isLanding)
    @push('scripts')
        <script>
            (function () {
                const CART_STORE_URL = @json(route('shop.api.checkout.cart.store'));
                const CART_BUNDLE_URL = @json(route('shop.api.checkout.cart.bundle.store'));
                const CART_INDEX_URL = @json(route('shop.api.checkout.cart.index'));
                const CHECKOUT_URL = @json(route('shop.checkout.onepage.index'));

                function getEmitter() {
                    return window.app && window.app.config && window.app.config.globalProperties
                        ? window.app.config.globalProperties.$emitter
                        : null;
                }

                function notify(type, message) {
                    const emitter = getEmitter();
                    if (emitter) {
                        emitter.emit('add-flash', { type: type, message: message });
                    } else if (type === 'error' || type === 'warning') {
                        alert(message);
                    }
                }

                function getXsrfTokenFromCookie() {
                    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
                    return match ? decodeURIComponent(match[1]) : null;
                }

                async function requestPost(url, payload, retried) {
                    if (window.axios) {
                        try {
                            return await window.axios.post(url, payload);
                        } catch (err) {
                            const status = err && err.response ? err.response.status : 0;
                            if (status === 419 && !retried) {
                                await window.axios.get(CART_INDEX_URL);
                                return requestPost(url, payload, true);
                            }
                            throw err;
                        }
                    }

                    const headers = {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    };
                    const xsrf = getXsrfTokenFromCookie();
                    if (xsrf) {
                        headers['X-XSRF-TOKEN'] = xsrf;
                    }

                    const res = await fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: headers,
                        body: JSON.stringify(payload),
                    });

                    if (res.status === 419 && !retried) {
                        await fetch(CART_INDEX_URL, { credentials: 'same-origin' });
                        return requestPost(url, payload, true);
                    }

                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        const error = new Error(data.message || 'Request failed');
                        error.response = { status: res.status, data: data };
                        throw error;
                    }

                    return { data: data };
                }

                async function addToCart(productId, quantity) {
                    const qty = Math.max(1, parseInt(quantity || 1, 10) || 1);
                    try {
                        const response = await requestPost(CART_STORE_URL, {
                            product_id: parseInt(productId, 10),
                            quantity: qty,
                        }, false);

                        const emitter = getEmitter();
                        if (emitter && response.data) {
                            if (response.data.data) {
                                emitter.emit('update-mini-cart', response.data.data);
                            }
                            emitter.emit('open-add-to-cart-modal');
                        } else if (response.data && response.data.message) {
                            notify('success', response.data.message);
                        }

                        return response.data;
                    } catch (error) {
                        const msg = error?.response?.data?.message || error?.message || 'Unable to add product to cart.';
                        notify('warning', msg);
                        throw error;
                    }
                }

                async function buyNow(productId, quantity) {
                    const qty = Math.max(1, parseInt(quantity || 1, 10) || 1);
                    try {
                        const response = await requestPost(CART_STORE_URL, {
                            product_id: parseInt(productId, 10),
                            quantity: qty,
                            is_buy_now: 1,
                        }, false);

                        const redirectUrl = response?.data?.redirect || CHECKOUT_URL;
                        window.location.href = redirectUrl;
                        return response.data;
                    } catch (error) {
                        const msg = error?.response?.data?.message || error?.message || 'Unable to proceed to checkout.';
                        notify('warning', msg);
                        throw error;
                    }
                }

                async function addBundle(productIds, isBuyNow) {
                    const ids = Array.isArray(productIds)
                        ? productIds.map((id) => parseInt(id, 10)).filter((id) => !isNaN(id))
                        : [];

                    try {
                        const response = await requestPost(CART_BUNDLE_URL, {
                            product_ids: ids,
                        }, false);

                        if (isBuyNow) {
                            window.location.href = CHECKOUT_URL;
                            return response.data;
                        }

                        const emitter = getEmitter();
                        if (emitter && response.data) {
                            if (response.data.data) {
                                emitter.emit('update-mini-cart', response.data.data);
                            }
                            emitter.emit('open-add-to-cart-modal');
                        } else if (response.data && response.data.message) {
                            notify('success', response.data.message);
                        }

                        return response.data;
                    } catch (error) {
                        const msg = error?.response?.data?.message || error?.message || 'Unable to add bundle to cart.';
                        notify('warning', msg);
                        throw error;
                    }
                }

                window.BonbonLP = {
                    addToCart: addToCart,
                    buyNow: buyNow,
                    addBundle: addBundle,
                };

                document.addEventListener('click', async function (event) {
                    const btn = event.target.closest('[data-bonbon-add-to-cart], [data-bonbon-buy-now], [data-bonbon-bundle]');
                    if (!btn || btn.disabled) {
                        return;
                    }

                    event.preventDefault();
                    btn.disabled = true;
                    btn.classList.add('opacity-70', 'pointer-events-none');

                    try {
                        if (btn.hasAttribute('data-bonbon-buy-now')) {
                            const productId = btn.getAttribute('data-bonbon-buy-now');
                            const qty = btn.getAttribute('data-qty') || 1;
                            await buyNow(productId, qty);
                        } else if (btn.hasAttribute('data-bonbon-add-to-cart')) {
                            const productId = btn.getAttribute('data-bonbon-add-to-cart');
                            const qty = btn.getAttribute('data-qty') || 1;
                            await addToCart(productId, qty);
                        } else if (btn.hasAttribute('data-bonbon-bundle')) {
                            const rawIds = btn.getAttribute('data-bonbon-bundle') || '';
                            const ids = rawIds.split(',').map((s) => s.trim()).filter(Boolean);
                            const isBuyNow = btn.getAttribute('data-buy-now') === '1' || btn.getAttribute('data-buy-now') === 'true';
                            await addBundle(ids, isBuyNow);
                        }
                    } catch (e) {
                        // Error already notified
                    } finally {
                        btn.disabled = false;
                        btn.classList.remove('opacity-70', 'pointer-events-none');
                    }
                });
            })();
        </script>
        {!! implode("\n", $extractedScripts) !!}
    @endPush
@endif
