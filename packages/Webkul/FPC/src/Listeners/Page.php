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

        $urlKeys
            ->filter()
            ->unique()
            ->each(function (string $urlKey) {
                ResponseCache::forget('/page/'.$urlKey);
                ResponseCache::forget('/lp/'.$urlKey);
            });
    }
}
