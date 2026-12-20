@php
    $channel = core()->getCurrentChannel();
@endphp

<!-- SEO Meta Content -->
@push ('meta')
    <meta
        name="title"
        content="{{ $channel->home_seo['meta_title'] ?? '' }}"
    />

    <meta
        name="description"
        content="{{ $channel->home_seo['meta_description'] ?? '' }}"
    />

    <meta
        name="keywords"
        content="{{ $channel->home_seo['meta_keywords'] ?? '' }}"
    />

    <meta property="og:type" content="website" />
    <meta property="og:title" content="{{ $channel->home_seo['meta_title'] ?? 'بون بون تويز ستور' }}" />
    <meta property="og:description" content="{{ $channel->home_seo['meta_description'] ?? 'بون بون تويز ستور - متجر ألعاب الأطفال الأول في الكويت' }}" />
    <meta property="og:url" content="{{ url('/') }}/" />
    <meta property="og:image" content="{{ core()->getCurrentChannel()->logo_url ?? bagisto_asset('images/logo.svg') }}" />

    <!-- Organization Schema -->
    <script type="application/ld+json">
    {!! json_encode([
        '@'.'context'   => 'https://schema.org',
        '@type'      => 'OnlineStore',
        '@id'        => url('/').'/#organization',
        'name'       => 'بون بون تويز ستور',
        'url'        => url('/').'/',
        'logo'       => core()->getCurrentChannel()->logo_url ?? bagisto_asset('images/logo.svg'),
        'areaServed' => [
            '@type' => 'Country',
            'name'  => 'Kuwait',
        ],
        'sameAs' => [
            'https://wa.me/+96592214430',
            'https://www.facebook.com/share/1Cw2H6hLBW/?mibextid=wwXIfr',
            'https://www.tiktok.com/@bonbon.kuwait',
            'https://snapchat.com/t/ma2NUtXn',
            'https://www.instagram.com/bonbon_kuwait',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}
    </script>

    <!-- WebSite Schema -->
    <script type="application/ld+json">
    {!! json_encode([
        '@'.'context'        => 'https://schema.org',
        '@type'           => 'WebSite',
        '@id'             => url('/').'/#website',
        'url'             => url('/').'/',
        'inLanguage'      => 'ar',
        'potentialAction' => [
            '@type'  => 'SearchAction',
            'target' => [
                '@type'       => 'EntryPoint',
                'urlTemplate' => route('shop.search.index').'?query={search_term_string}',
            ],
            'query-input' => 'required name=search_term_string',
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}
    </script>
@endPush

@push('canonical')
    <link rel="canonical" href="{{ url('/') }}" />
@endpush

@push('scripts')
    @if(! empty($categories))
        <script>
            localStorage.setItem('categories', JSON.stringify(@json($categories)));
        </script>
    @endif
@endpush

@if (config('store_features.under_one_dinar.hide_from_storefront', false))
    @push('styles')
        <style>
            /* Hide under-1-dinar group card from homepage static sections & center remaining offer banner */
            .groups-wrap .group-card:has(a[href*="under-1-dinar"]),
            .groups-wrap .group-card-rect:has(a[href*="under-1-dinar"]),
            .groups-wrap .group-card-banner:has(a[href*="under-1-dinar"]),
            .groups-wrap a[href*="under-1-dinar"] {
                display: none !important;
            }
            .groups-wrap .groups-rects {
                justify-content: center !important;
            }
            .groups-wrap .groups-rects .group-card-rect {
                width: 100% !important;
                max-width: 600px !important;
                margin: 0 auto !important;
            }
        </style>
    @endpush
@endif

<x-shop::layouts>
    <!-- Page Title -->
    <x-slot:title>
        {{  $channel->home_seo['meta_title'] ?? '' }}
    </x-slot>

    <!-- Main Store Heading H1 -->
    <h1 class="sr-only">بون بون تويز ستور - متجر ألعاب الأطفال الأول في الكويت</h1>

    <!-- Loop over the theme customization -->
    @foreach ($customizations as $customization)
        @php ($data = $customization->options) @endphp

        <!-- Static content -->
        @switch ($customization->type)
            @case ($customization::IMAGE_CAROUSEL)
                @php
                    if (config('store_features.under_one_dinar.hide_from_storefront', false)) {
                        $hiddenSlug = config('store_features.under_one_dinar.slug', 'under-1-dinar');

                        if (! empty($data['images']) && is_array($data['images'])) {
                            $data['images'] = array_values(array_filter(
                                $data['images'],
                                fn ($slide) => ! str_contains($slide['link'] ?? '', $hiddenSlug)
                            ));
                        }
                    }
                @endphp

                <!-- Image Carousel -->
                <x-shop::carousel
                    :options="$data"
                    aria-label="{{ trans('shop::app.home.index.image-carousel') }}"
                />

                @break
            @case ($customization::STATIC_CONTENT)
                <!-- push style -->
                @if (! empty($data['css']))
                    @push ('styles')
                        <style>
                            {{ $data['css'] }}
                        </style>
                    @endpush
                @endif

                <!-- render html -->
                @if (! empty($data['html']))
                    {!! $data['html'] !!}
                @endif

                @break
            @case ($customization::CATEGORY_CAROUSEL)
                <!-- Categories carousel -->
                <x-shop::categories.carousel
                    :title="$data['title'] ?? ''"
                    :src="route('shop.api.categories.index', $data['filters'] ?? [])"
                    :navigation-link="route('shop.home.index')"
                    aria-label="{{ trans('shop::app.home.index.categories-carousel') }}"
                />

                @break
            @case ($customization::PRODUCT_CAROUSEL)
                @php
                    $carouselFilters = $data['filters'] ?? [];
                    $apiFilters = $carouselFilters;

                    if (! empty($carouselExcludeIds[$customization->id])) {
                        $apiFilters['exclude_ids'] = implode(',', $carouselExcludeIds[$customization->id]);
                    }
                @endphp

                <!-- Product Carousel -->
                <x-shop::products.carousel
                    :title="$data['title'] ?? ''"
                    :src="route('shop.api.products.index', $apiFilters)"
                    :navigation-link="route('shop.search.index', $carouselFilters)"
                    :initial-products="$carouselProducts[$customization->id] ?? []"
                    aria-label="{{ trans('shop::app.home.index.product-carousel') }}"
                />

                @break
        @endswitch
    @endforeach
</x-shop::layouts>

@push('styles')
    <style>
        /* Mobile responsive adjustments for custom home sections */
        @media (max-width: 768px) {
            /* General safety rail to prevent page-wide horizontal scroll */
            html, body {
                overflow-x: hidden !important;
                width: 100% !important;
            }

            /* Section Title wrapper responsive spacing and alignment */
            .groups-wrap > div:first-child {
                margin-bottom: 24px !important;
                gap: 8px !important;
            }
            .groups-wrap > div:first-child > div[style*="border-bottom"] {
                max-width: 40px !important;
                border-bottom-width: 2px !important;
            }
            .groups-wrap > div:first-child > span {
                font-size: 18px !important;
            }
            .groups-wrap > div:first-child > h2 {
                font-size: 20px !important;
                text-align: center !important;
            }

            /* "Shop by Categories" - 4 columns layout for circles */
            .groups-circles {
                justify-content: center !important;
                gap: 12px !important;
                margin-bottom: 20px !important;
            }
            .groups-circles .group-card {
                width: 22% !important;
                max-width: 80px !important;
            }
            .groups-circles .group-card a {
                gap: 6px !important;
            }
            .groups-circles .group-card span {
                font-size: 11px !important;
                line-height: 1.2 !important;
            }

            /* "Shop by Categories" - rectangle links layout */
            .groups-rects {
                flex-direction: column !important;
                align-items: center !important;
                gap: 15px !important;
            }
            .groups-rects .group-card-rect {
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
            }
            .groups-rects .g-img-rect {
                height: 120px !important;
            }
            .groups-rects .g-img-rect span {
                font-size: 20px !important;
            }

            /* "Shop by Age" - pills layout */
            .groups-wrap .groups-inner {
                gap: 10px !important;
                justify-content: center !important;
            }
            .age-pill a {
                padding: 10px 20px !important;
                font-size: 15px !important;
                border-radius: 20px !important;
            }

            /* "Who are you shopping for?" - banners layout */
            .group-card-banner {
                width: 48% !important;
                min-width: 0 !important;
                max-width: 100% !important;
            }
            .group-card-banner .g-img-banner {
                height: 150px !important;
                border-radius: 16px !important;
            }
            .group-card-banner .g-img-banner span {
                font-size: 22px !important;
            }
        }
    </style>
@endpush

