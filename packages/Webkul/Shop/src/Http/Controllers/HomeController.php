<?php

namespace Webkul\Shop\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Shop\Http\Requests\ContactRequest;
use Webkul\Shop\Http\Resources\CategoryTreeResource;
use Webkul\Shop\Http\Resources\ProductResource;
use Webkul\Shop\Mail\ContactUs;
use Webkul\Theme\Repositories\ThemeCustomizationRepository;

class HomeController extends Controller
{
    /**
     * Using const variable for status
     */
    const STATUS = 1;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ThemeCustomizationRepository $themeCustomizationRepository,
        protected CategoryRepository $categoryRepository,
        protected ProductRepository $productRepository
    ) {}

    /**
     * Loads the home page for the storefront.
     *
     * @return View
     */
    public function index()
    {
        $customizations = $this->themeCustomizationRepository->orderBy('sort_order')->findWhere([
            'status' => self::STATUS,
            'channel_id' => core()->getCurrentChannel()->id,
            'theme_code' => core()->getCurrentChannel()->theme,
        ]);

        $hiddenSlug = config('store_features.under_one_dinar.slug', 'under-1-dinar');

        $categories = $this->categoryRepository
            ->getVisibleCategoryTree(core()->getCurrentChannel()->root_category_id)
            ->when(
                config('store_features.under_one_dinar.hide_from_storefront', false),
                fn ($collection) => $collection->reject(fn ($category) => $category->slug === $hiddenSlug)->values()
            );

        $categories = CategoryTreeResource::collection($categories);

        $carouselData = $this->resolveCarouselData($customizations);
        $carouselExcludeIds = $carouselData['exclude_ids'];
        $carouselProducts = $carouselData['products'];

        return view('shop::home.index', compact('customizations', 'categories', 'carouselExcludeIds', 'carouselProducts'));
    }

    /**
     * Compute per-carousel product IDs to exclude and preload initial product lists server-side.
     */
    public function resolveCarouselData($customizations): array
    {
        $productCarousels = $customizations
            ->filter(fn ($customization) => $customization->type === $customization::PRODUCT_CAROUSEL)
            ->values();

        $carouselExcludeIds = [];
        $carouselProducts = [];

        if ($productCarousels->isEmpty()) {
            return [
                'exclude_ids' => $carouselExcludeIds,
                'products' => $carouselProducts,
            ];
        }

        $searchEngine = 'database';

        if (core()->getConfigData('catalog.products.search.engine') == 'elastic') {
            $searchEngine = core()->getConfigData('catalog.products.search.storefront_mode');
        }

        $channelId = core()->getCurrentChannel()->id;
        $seenProductIds = [];

        $underOneExcludedIds = [];

        if (config('store_features.under_one_dinar.hide_from_storefront', false)) {
            $underOneSlug = config('store_features.under_one_dinar.slug', 'under-1-dinar');
            $underOneExcludedIds = DB::table('product_categories')
                ->join('category_translations', 'product_categories.category_id', '=', 'category_translations.category_id')
                ->where('category_translations.slug', $underOneSlug)
                ->pluck('product_categories.product_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->toArray();
        }

        foreach ($productCarousels as $customization) {
            $filters = $customization->options['filters'] ?? [];
            $excludeForThis = $seenProductIds;

            if (! empty($underOneExcludedIds) && empty($filters['category_id'])) {
                $excludeForThis = array_values(array_unique(array_merge($excludeForThis, $underOneExcludedIds)));
            }

            $carouselExcludeIds[$customization->id] = $excludeForThis;

            $queryParams = array_merge($filters, [
                'channel_id' => $channelId,
                'status' => 1,
                'visible_individually' => 1,
            ]);

            if (! empty($excludeForThis)) {
                $queryParams['exclude_ids'] = implode(',', $excludeForThis);
            }

            $products = $this->productRepository
                ->setSearchEngine($searchEngine)
                ->getAll($queryParams);

            $carouselProducts[$customization->id] = ProductResource::collection($products)->resolve();

            $seenProductIds = array_values(array_unique(array_merge(
                $seenProductIds,
                $products->pluck('id')->all()
            )));
        }

        return [
            'exclude_ids' => $carouselExcludeIds,
            'products' => $carouselProducts,
        ];
    }

    /**
     * Compute per-carousel product IDs to exclude so products do not repeat across homepage carousels.
     */
    public function resolveCarouselExcludeIds($customizations): array
    {
        return $this->resolveCarouselData($customizations)['exclude_ids'];
    }

    /**
     * Loads the home page for the storefront if something wrong.
     *
     * @return \Exception
     */
    public function notFound()
    {
        abort(404);
    }

    /**
     * Summary of contact.
     *
     * @return View
     */
    public function contactUs()
    {
        return view('shop::home.contact-us');
    }

    /**
     * Summary of store.
     *
     * @return RedirectResponse
     */
    public function sendContactUsMail(ContactRequest $contactRequest)
    {
        try {
            Mail::queue(new ContactUs($contactRequest->only([
                'name',
                'email',
                'contact',
                'message',
            ])));

            session()->flash('success', trans('shop::app.home.thanks-for-contact'));
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());

            report($e);
        }

        return back();
    }
}
