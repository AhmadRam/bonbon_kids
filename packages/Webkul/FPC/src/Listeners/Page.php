<?php

namespace Webkul\FPC\Listeners;

use Spatie\ResponseCache\Facades\ResponseCache;
use Webkul\CMS\Repositories\PageRepository;

class Page
{
    /**
     * Create a new listener instance.
     *
     * @return void
     */
    public function __construct(protected PageRepository $pageRepository) {}

    /**
     * After page update
     *
     * @param  \Webkul\CMS\Contracts\Page  $page
     * @return void
     */
    public function afterUpdate($page)
    {
        $this->forgetPageUrls($page);
    }

    /**
     * Before page delete
     *
     * @param  int  $pageId
     * @return void
     */
    public function beforeDelete($pageId)
    {
        $page = $this->pageRepository->find($pageId);

        $this->forgetPageUrls($page);
    }

    /**
     * Forget cached URLs for all translations of a CMS/landing page.
     *
     * @param  \Webkul\CMS\Contracts\Page|null  $page
     * @return void
     */
    protected function forgetPageUrls($page): void
    {
        if (! $page) {
            return;
        }

        $urlKeys = collect([$page->url_key]);

        if (method_exists($page, 'translations')) {
            $urlKeys = $urlKeys->merge(
                $page->translations()->pluck('url_key')
            );
        }

        $this->forgetSlugs($urlKeys);
    }

    /**
     * Forget response cache entries for the given CMS/landing slugs across all channels, locales, and currencies.
     *
     * @param  iterable<int, string|null>  $urlKeys
     */
    public function forgetSlugs(iterable $urlKeys): void
    {
        $slugs = collect($urlKeys)
            ->map(fn ($slug) => trim((string) $slug, '/'))
            ->filter()
            ->unique()
            ->values();

        if ($slugs->isEmpty()) {
            return;
        }

        $rawAppUrl = rtrim((string) config('app.url'), '/');
        $scheme = ($rawAppUrl !== '' ? parse_url($rawAppUrl, PHP_URL_SCHEME) : null) ?: 'https';
        $channels = core()->getAllChannels() ?? [];

        foreach ($channels as $channel) {
            $baseUrls = [''];

            if ($rawAppUrl !== '') {
                $baseUrls[] = $rawAppUrl;
            }

            if (! empty($channel->hostname)) {
                $hostname = rtrim(trim((string) $channel->hostname), '/');

                if ($hostname !== '') {
                    if (! preg_match('#^https?://#i', $hostname)) {
                        $hostname = $scheme.'://'.$hostname;
                    }

                    $baseUrls[] = $hostname;
                }
            }

            $baseUrls = array_values(array_unique($baseUrls));
            $urls = [];

            foreach ($baseUrls as $base) {
                foreach ($slugs as $slug) {
                    $urls[] = ($base !== '' ? $base : '').'/page/'.$slug;
                    $urls[] = ($base !== '' ? $base : '').'/lp/'.$slug;
                }
            }

            foreach ($channel->locales ?? [] as $locale) {
                foreach ($channel->currencies ?? [] as $currency) {
                    $suffix = $channel->code.'-'.$locale->code.'-'.$currency->code.'-';

                    ResponseCache::selectCachedItems()
                        ->forUrls($urls)
                        ->usingSuffix($suffix)
                        ->forget();
                }
            }
        }
    }
}
