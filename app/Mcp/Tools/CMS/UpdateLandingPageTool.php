<?php

namespace App\Mcp\Tools\CMS;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Webkul\CMS\Repositories\PageRepository;
use Webkul\Core\Repositories\ChannelRepository;

#[Name('update_landing_page')]
#[Description('Update an existing landing or CMS page (HTML content, layout, slug, title, or SEO fields) across all locales or a specific locale.')]
class UpdateLandingPageTool extends BaseLandingPageTool
{
    public function handle(
        Request $request,
        PageRepository $pageRepository,
        ChannelRepository $channelRepository
    ): Response {
        if ($authError = $this->checkPermission('cms.edit')) {
            return $authError;
        }

        $id = $request->get('id');
        $urlKey = $request->get('url_key');

        if (! $id && ! $urlKey) {
            return $this->errorResponse('Either page id or url_key must be provided to identify the page.');
        }

        $page = $this->resolvePage($pageRepository, $id, $urlKey);

        if (! $page) {
            return $this->errorResponse('Landing page not found.');
        }

        $oldSlugs = $page->translations->pluck('url_key')->filter()->all();
        $newUrlKey = null;

        if ($request->has('new_url_key') && filled($request->get('new_url_key'))) {
            $newUrlKey = Str::slug((string) $request->get('new_url_key'));

            if ($newUrlKey === '') {
                return $this->errorResponse('Invalid new_url_key.');
            }

            if (! $pageRepository->isUrlKeyUnique($page->id, $newUrlKey)) {
                return $this->errorResponse("The url_key [{$newUrlKey}] is already used by another page.");
            }
        }

        if ($request->has('layout') && filled($request->get('layout'))) {
            $layout = trim((string) $request->get('layout'));

            if (! in_array($layout, self::ALLOWED_LAYOUTS, true)) {
                return $this->errorResponse('Invalid layout. Allowed values: '.implode(', ', self::ALLOWED_LAYOUTS));
            }

            $page->layout = $layout;
        }

        $targetLocale = strtolower(trim((string) $request->get('locale', 'all'))) ?: 'all';
        $allLocales = core()->getAllLocales()->pluck('code')->all();

        if ($targetLocale !== 'all' && ! in_array($targetLocale, $allLocales, true)) {
            return $this->errorResponse("Invalid locale [{$targetLocale}]. Available locales: ".implode(', ', $allLocales));
        }

        $localesToUpdate = $targetLocale === 'all' ? $allLocales : [$targetLocale];

        $localeOverrides = [
            'ar' => [
                'page_title' => $request->get('ar_page_title'),
                'html_content' => $request->get('ar_html_content'),
                'meta_title' => $request->get('ar_meta_title'),
                'meta_description' => $request->get('ar_meta_description'),
            ],
            'en' => [
                'page_title' => $request->get('en_page_title'),
                'html_content' => $request->get('en_html_content'),
                'meta_title' => $request->get('en_meta_title'),
                'meta_description' => $request->get('en_meta_description'),
            ],
        ];

        Event::dispatch('cms.page.update.before', $page->id);

        $fallbackTranslation = $page->translations->first();

        foreach ($localesToUpdate as $localeCode) {
            $translation = $page->translateOrNew($localeCode);
            $override = $localeOverrides[$localeCode] ?? [];

            if ($newUrlKey !== null) {
                $translation->url_key = $newUrlKey;
            } elseif (empty($translation->url_key)) {
                $translation->url_key = $fallbackTranslation?->url_key ?? (string) $urlKey;
            }

            $title = $override['page_title'] ?? ($request->has('page_title') ? $request->get('page_title') : null);
            if ($title !== null && $title !== '') {
                $translation->page_title = trim((string) $title);
            } elseif (empty($translation->page_title)) {
                $translation->page_title = $fallbackTranslation?->page_title ?? 'Landing Page';
            }

            $html = $override['html_content'] ?? ($request->has('html_content') ? $request->get('html_content') : null);
            if ($html !== null) {
                $translation->html_content = str_replace('=&gt;', '=>', (string) $html);
            }

            $metaTitle = $override['meta_title'] ?? ($request->has('meta_title') ? $request->get('meta_title') : null);
            if ($metaTitle !== null) {
                $translation->meta_title = (string) $metaTitle;
            }

            $metaDescription = $override['meta_description'] ?? ($request->has('meta_description') ? $request->get('meta_description') : null);
            if ($metaDescription !== null) {
                $translation->meta_description = (string) $metaDescription;
            }

            if ($request->has('meta_keywords')) {
                $translation->meta_keywords = (string) $request->get('meta_keywords');
            }
        }

        $page->save();

        if ($page->channels->isEmpty()) {
            $page->channels()->sync($channelRepository->all()->pluck('id')->toArray());
        }

        $page->refresh();

        Event::dispatch('cms.page.update.after', $page);

        $newSlugs = $page->translations()->pluck('url_key')->filter()->all();
        $this->forgetPageCache(array_merge($oldSlugs, $newSlugs));

        $currentSlug = (string) ($newUrlKey ?? $page->translations()->first()?->url_key ?? '');

        return $this->successResponse('Landing page updated successfully.', array_merge([
            'id' => $page->id,
            'url_key' => $currentSlug,
            'layout' => $page->layout ?: 'default',
            'updated_locales' => $localesToUpdate,
        ], $currentSlug !== '' ? $this->publicUrls($currentSlug) : []));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The page ID to update.'),
            'url_key' => $schema->string()->description('Current page URL slug (used to find the page if id is omitted).'),
            'new_url_key' => $schema->string()->description('Optional new URL slug to rename the page URL.'),
            'layout' => $schema->string()->description('Layout mode: landing-blank, landing, or default.'),
            'locale' => $schema->string()->description('Target locale to update: "all" (default), "ar", or "en".'),
            'page_title' => $schema->string()->description('Updated page title.'),
            'html_content' => $schema->string()->description('Updated HTML/CSS/JS content.'),
            'meta_title' => $schema->string()->description('Updated SEO meta title.'),
            'meta_description' => $schema->string()->description('Updated SEO meta description.'),
            'meta_keywords' => $schema->string()->description('Updated SEO meta keywords.'),
            'ar_page_title' => $schema->string()->description('Arabic-specific page title override.'),
            'ar_html_content' => $schema->string()->description('Arabic-specific HTML content override.'),
            'ar_meta_title' => $schema->string()->description('Arabic-specific SEO meta title override.'),
            'ar_meta_description' => $schema->string()->description('Arabic-specific SEO meta description override.'),
            'en_page_title' => $schema->string()->description('English-specific page title override.'),
            'en_html_content' => $schema->string()->description('English-specific HTML content override.'),
            'en_meta_title' => $schema->string()->description('English-specific SEO meta title override.'),
            'en_meta_description' => $schema->string()->description('English-specific SEO meta description override.'),
        ];
    }
}
