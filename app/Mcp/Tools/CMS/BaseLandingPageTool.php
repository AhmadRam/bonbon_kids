<?php

namespace App\Mcp\Tools\CMS;

use App\Mcp\Tools\BaseAdminTool;
use Spatie\ResponseCache\Facades\ResponseCache;
use Webkul\CMS\Contracts\Page;
use Webkul\CMS\Repositories\PageRepository;

abstract class BaseLandingPageTool extends BaseAdminTool
{
    /**
     * Supported page layout modes.
     *
     * @var array<int, string>
     */
    protected const ALLOWED_LAYOUTS = [
        'default',
        'landing',
        'landing-blank',
    ];

    /**
     * Find a CMS / landing page by ID or any translation url_key.
     */
    protected function resolvePage(PageRepository $pageRepository, mixed $id, mixed $urlKey): ?Page
    {
        if ($id) {
            return $pageRepository->with(['translations', 'channels'])->find((int) $id);
        }

        if ($urlKey) {
            return $pageRepository->getModel()->newQuery()
                ->with(['translations', 'channels'])
                ->whereTranslation('url_key', trim((string) $urlKey))
                ->first();
        }

        return null;
    }

    /**
     * Purge full-page response cache for all given URL keys.
     *
     * @param  iterable<int, string|null>  $urlKeys
     */
    protected function forgetPageCache(iterable $urlKeys): void
    {
        collect($urlKeys)
            ->filter()
            ->unique()
            ->each(function (string $slug): void {
                ResponseCache::forget('/lp/'.$slug);
                ResponseCache::forget('/page/'.$slug);
            });
    }

    /**
     * Format public storefront URLs for a slug.
     *
     * @return array{landing_url: string, cms_url: string}
     */
    protected function publicUrls(string $urlKey): array
    {
        return [
            'landing_url' => url('/lp/'.$urlKey),
            'cms_url' => url('/page/'.$urlKey),
        ];
    }
}
