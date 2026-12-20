<?php

namespace Webkul\Shop\Http\Controllers\API;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Checkout\Facades\Cart;
use Webkul\Marketing\Jobs\UpdateCreateSearchTerm as UpdateCreateSearchTermJob;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Shop\Http\Resources\ProductResource;

class ProductController extends APIController
{
    /**
     * Create a controller instance.
     *
     * @return void
     */
    public function __construct(
        protected CategoryRepository $categoryRepository,
        protected ProductRepository $productRepository
    ) {}

    /**
     * Product listings.
     */
    public function index(): JsonResource|JsonResponse
    {
        $searchEngine = 'database';

        if (core()->getConfigData('catalog.products.search.engine') == 'elastic') {
            $searchEngine = core()->getConfigData('catalog.products.search.storefront_mode');
        }

        $searchData = $this->resolveSearchQueryData($searchEngine);

        $query = $searchData['effective_query'] ?? $searchData['original_query'];

        $params = request()->query();

        $canUseGuestCache = empty($query)
            && ! auth()->guard('customer')->check()
            && ! request()->boolean('no_cache');

        $cacheKey = null;

        if ($canUseGuestCache) {
            $sortedParams = $params;
            ksort($sortedParams);

            $cacheKey = sprintf(
                'shop_api_products:%d:%s:%s:%s',
                core()->getCurrentChannel()->id,
                app()->getLocale(),
                core()->getCurrentCurrencyCode(),
                md5(json_encode($sortedParams))
            );

            $cachedPayload = Cache::get($cacheKey);

            if (is_array($cachedPayload)) {
                return response()->json($cachedPayload)->header('X-Product-Cache', 'HIT');
            }
        }

        if (isset($params['rand']) && ! isset($params['sort'])) {
            $params['sort'] = 'rand';
            $params['order'] = is_numeric($params['rand']) ? (int) $params['rand'] : 'rand';
        }

        if (isset($params['group'])) {
            $groupValues = explode(',', $params['group']);
            $mappedIds = [];
            foreach ($groupValues as $value) {
                if (is_numeric($value)) {
                    $mappedIds[] = $value;

                    continue;
                }

                $option = DB::table('attribute_options')
                    ->join('attribute_option_translations', 'attribute_options.id', '=', 'attribute_option_translations.attribute_option_id')
                    ->whereIn('attribute_options.attribute_id', function ($q) {
                        $q->select('id')->from('attributes')->where('code', 'group');
                    })
                    ->where(function ($q) use ($value) {
                        $q->where('attribute_option_translations.label', $value)
                            ->orWhere('attribute_options.admin_name', $value)
                            ->orWhere(DB::raw('LOWER(attribute_option_translations.label)'), strtolower($value))
                            ->orWhere(DB::raw('LOWER(attribute_options.admin_name)'), strtolower($value))
                            ->orWhere(DB::raw("REPLACE(LOWER(attribute_options.admin_name), ' ', '-')"), strtolower($value))
                            ->orWhere(DB::raw("REPLACE(LOWER(attribute_option_translations.label), ' ', '-')"), strtolower($value));
                    })
                    ->first();

                if ($option) {
                    $mappedIds[] = $option->attribute_option_id;
                }
            }

            if (! empty($mappedIds)) {
                $params['group'] = implode(',', $mappedIds);
            }
        }

        $shouldExcludeUnderOne = request()->boolean('exclude_under_one_dinar')
            || (config('store_features.under_one_dinar.hide_from_storefront', false) && empty(request('category_id')));

        if ($shouldExcludeUnderOne) {
            $underOneSlug = config('store_features.under_one_dinar.slug', 'under-1-dinar');
            $underOneProductIds = DB::table('product_categories')
                ->join('category_translations', 'product_categories.category_id', '=', 'category_translations.category_id')
                ->where('category_translations.slug', $underOneSlug)
                ->pluck('product_categories.product_id')
                ->unique()
                ->toArray();

            if (! empty($underOneProductIds)) {
                $existingExcluded = ! empty($params['exclude_ids']) ? explode(',', (string) $params['exclude_ids']) : [];
                $params['exclude_ids'] = implode(',', array_unique(array_merge($existingExcluded, $underOneProductIds)));
            }
        }

        $products = $this->productRepository
            ->setSearchEngine($searchEngine)
            ->getAll(array_merge($params, [
                'query' => $query,
                'channel_id' => core()->getCurrentChannel()->id,
                'status' => 1,
                'visible_individually' => 1,
            ]));

        if (! empty($query)) {
            /**
             * Update or create search term only if
             * there is only one filter that is query param
             */
            if (count(request()->except(['mode', 'sort', 'limit'])) == 1) {
                UpdateCreateSearchTermJob::dispatch([
                    'term' => $query,
                    'results' => $products->total(),
                    'channel_id' => core()->getCurrentChannel()->id,
                    'locale' => app()->getLocale(),
                ]);
            }
        }

        $resource = ProductResource::collection($products);

        if ($cacheKey !== null) {
            $payload = $resource->response()->getData(true);
            Cache::put($cacheKey, $payload, now()->addSeconds(120));

            return response()->json($payload)->header('X-Product-Cache', 'MISS');
        }

        return $resource;
    }

    /**
     * Resolve search query data.
     */
    protected function resolveSearchQueryData($searchEngine): array
    {
        if (request()->query('suggest', '') === '0') {
            return [
                'original_query' => request()->query('query', ''),
                'effective_query' => null,
            ];
        }

        $originalQuery = request()->query('query', '');

        return [
            'original_query' => $originalQuery,
            'effective_query' => $this->getEffectiveQuery($originalQuery, $searchEngine),
        ];
    }

    /**
     * It will return the effective query based on the search engine.
     */
    protected function getEffectiveQuery(string $originalQuery, string $searchEngine): ?string
    {
        $effectiveQuery = $this->productRepository->setSearchEngine($searchEngine)->getSuggestions($originalQuery);

        return $effectiveQuery;
    }

    /**
     * Related product listings.
     *
     * @param  int  $id
     */
    public function relatedProducts($id): JsonResource
    {
        $product = $this->productRepository->findOrFail($id);

        $relatedProducts = $this->applyActiveVisibilityFilter($product->related_products())
            ->take(core()->getConfigData('catalog.products.product_view_page.no_of_related_products'))
            ->get();

        return ProductResource::collection($relatedProducts);
    }

    /**
     * Up-sell product listings.
     *
     * @param  int  $id
     */
    public function upSellProducts($id): JsonResource
    {
        $product = $this->productRepository->findOrFail($id);

        $upSellProducts = $this->applyActiveVisibilityFilter($product->up_sells())
            ->take(core()->getConfigData('catalog.products.product_view_page.no_of_up_sells_products'))
            ->get();

        return ProductResource::collection($upSellProducts);
    }

    /**
     * Restrict product relation queries to active and individually visible products.
     */
    protected function applyActiveVisibilityFilter($query)
    {
        foreach (['status', 'visible_individually'] as $attributeCode) {
            $query->whereHas('attribute_values', function ($attributeQuery) use ($attributeCode) {
                $attributeQuery->whereHas('attribute', fn ($attr) => $attr->where('code', $attributeCode))
                    ->where('boolean_value', 1);
            });
        }

        return $query;
    }

    /**
     * Same category product listings.
     *
     * @param  int  $id
     */
    public function sameCategoryProducts($id): JsonResource
    {
        $product = $this->productRepository->findOrFail($id);

        $categoryIds = $product->categories->pluck('id')->implode(',');

        if (empty($categoryIds)) {
            return ProductResource::collection(collect());
        }

        $searchEngine = 'database';

        if (core()->getConfigData('catalog.products.search.engine') == 'elastic') {
            $searchEngine = core()->getConfigData('catalog.products.search.storefront_mode');
        }

        $params = [
            'category_id' => $categoryIds,
            'channel_id' => core()->getCurrentChannel()->id,
            'status' => 1,
            'visible_individually' => 1,
            'limit' => core()->getConfigData('catalog.products.product_view_page.no_of_related_products') ?: 10,
            'sort' => 'rand',
            'order' => 'rand',
        ];

        $sameCategoryProducts = $this->productRepository
            ->setSearchEngine($searchEngine)
            ->getAll($params)
            ->filter(function ($item) use ($product) {
                return $item->id != $product->id;
            });

        return ProductResource::collection($sameCategoryProducts);
    }

    /**
     * Cart category product listings.
     */
    public function cartCategoryProducts(): JsonResource
    {
        $cart = Cart::getCart();

        if (! $cart || ! $cart->items->count()) {
            return ProductResource::collection(collect());
        }

        $categoryIds = [];
        foreach ($cart->items as $item) {
            $product = $item->product;
            if ($product) {
                $categoryIds = array_merge($categoryIds, $product->categories->pluck('id')->toArray());
            }
        }

        $categoryIds = array_unique($categoryIds);

        if (empty($categoryIds)) {
            return ProductResource::collection(collect());
        }

        $cartProductIds = $cart->items->pluck('product_id')->toArray();

        $searchEngine = 'database';

        if (core()->getConfigData('catalog.products.search.engine') == 'elastic') {
            $searchEngine = core()->getConfigData('catalog.products.search.storefront_mode');
        }

        $params = [
            'category_id' => implode(',', $categoryIds),
            'channel_id' => core()->getCurrentChannel()->id,
            'status' => 1,
            'visible_individually' => 1,
            'limit' => 10,
            'sort' => 'rand',
            'order' => 'rand',
        ];

        $cartCategoryProducts = $this->productRepository
            ->setSearchEngine($searchEngine)
            ->getAll($params)
            ->filter(function ($item) use ($cartProductIds) {
                return ! in_array($item->id, $cartProductIds);
            });

        return ProductResource::collection($cartCategoryProducts);
    }

    /**
     * Get products from the hidden under-1-dinar category for cart upsell.
     */
    public function underOneDinarProducts(): JsonResource
    {
        $slug = config('store_features.under_one_dinar.slug', 'under-1-dinar');
        $category = $this->categoryRepository->findBySlug($slug);

        if (! $category || ! $category->status) {
            return ProductResource::collection(collect());
        }

        $searchEngine = 'database';

        if (core()->getConfigData('catalog.products.search.engine') == 'elastic') {
            $searchEngine = core()->getConfigData('catalog.products.search.storefront_mode');
        }

        $products = $this->productRepository
            ->setSearchEngine($searchEngine)
            ->getAll([
                'category_id' => $category->id,
                'channel_id' => core()->getCurrentChannel()->id,
                'status' => 1,
                'visible_individually' => 1,
                'allow_under_one_dinar' => true,
                'limit' => config('store_features.under_one_dinar.max_upsell_items', 12),
                'sort' => 'rand',
                'order' => 'rand',
            ]);

        return ProductResource::collection($products)->additional([
            'meta' => [
                'min_cart_subtotal' => (float) config('store_features.under_one_dinar.min_cart_subtotal', 10.0),
                'category_name' => $category->name,
            ],
        ]);
    }
}
