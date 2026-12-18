<?php

namespace App\Mcp\Tools\CMS;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Webkul\CMS\Models\PageTranslationProxy;
use Webkul\CMS\Repositories\PageRepository;
use Webkul\Core\Repositories\ChannelRepository;

#[Name('create_landing_page')]
#[Description('Create a new high-converting product landing page or CMS page with full HTML/CSS/JS, bilingual Arabic/English support, SEO tags, and standalone or storefront layout.')]
class CreateLandingPageTool extends BaseLandingPageTool
{
    public function handle(
        Request $request,
        PageRepository $pageRepository,
        ChannelRepository $channelRepository
    ): Response {
        if ($authError = $this->checkPermission('cms.create')) {
            return $authError;
        }

        $pageTitle = trim((string) $request->get('page_title', ''));
        $rawUrlKey = trim((string) $request->get('url_key', ''));
        $htmlContent = (string) $request->get('html_content', '');
        $layout = trim((string) $request->get('layout', 'landing-blank')) ?: 'landing-blank';

        if ($pageTitle === '' || $rawUrlKey === '' || trim($htmlContent) === '') {
            return $this->errorResponse('Validation failed: page_title, url_key, and html_content are required.');
        }

        if (! in_array($layout, self::ALLOWED_LAYOUTS, true)) {
            return $this->errorResponse('Invalid layout. Allowed values: '.implode(', ', self::ALLOWED_LAYOUTS));
        }

        $urlKey = Str::slug($rawUrlKey);

        if ($urlKey === '') {
            return $this->errorResponse('Invalid url_key: could not generate a valid URL slug.');
        }

        $exists = PageTranslationProxy::modelClass()::where('url_key', $urlKey)->exists();

        if ($exists) {
            return $this->errorResponse("A page with url_key [{$urlKey}] already exists. Choose a unique url_key or use update_landing_page.");
        }

        $metaTitle = trim((string) $request->get('meta_title', $pageTitle)) ?: $pageTitle;
        $metaDescription = (string) $request->get('meta_description', '');
        $metaKeywords = (string) $request->get('meta_keywords', '');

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

        $channels = $channelRepository->all()->pluck('id')->toArray();

        // Build per-locale payload explicitly without top-level translated keys
        // so PageRepository::create() preserves locale-specific Arabic/English content.
        $payload = [
            'layout' => $layout,
            'channels' => $channels,
        ];

        foreach (core()->getAllLocales() as $locale) {
            $code = $locale->code;
            $override = $localeOverrides[$code] ?? [];

            $payload[$code] = [
                'page_title' => filled($override['page_title'] ?? null) ? trim((string) $override['page_title']) : $pageTitle,
                'url_key' => $urlKey,
                'html_content' => filled($override['html_content'] ?? null) ? (string) $override['html_content'] : $htmlContent,
                'meta_title' => filled($override['meta_title'] ?? null) ? trim((string) $override['meta_title']) : $metaTitle,
                'meta_description' => filled($override['meta_description'] ?? null) ? (string) $override['meta_description'] : $metaDescription,
                'meta_keywords' => $metaKeywords,
            ];
        }

        Event::dispatch('cms.page.create.before');

        $page = $pageRepository->create($payload);

        Event::dispatch('cms.page.create.after', $page);

        $this->forgetPageCache([$urlKey]);

        $adminPrefix = trim((string) config('app.admin_url', 'admin'), '/');

        return $this->successResponse('Landing page created successfully.', array_merge([
            'id' => $page->id,
            'url_key' => $urlKey,
            'layout' => $page->layout,
            'admin_edit_url' => url("/{$adminPrefix}/cms/edit/{$page->id}"),
        ], $this->publicUrls($urlKey)));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'page_title' => $schema->string()->description('Page title (also used as default meta title).')->required(),
            'url_key' => $schema->string()->description('Unique URL slug (e.g. "summer-toy-offer"). Accessible at /lp/{url_key} and /page/{url_key}.')->required(),
            'html_content' => $schema->string()->description('Full HTML content of the landing page. Supports Tailwind classes, <style> tags, <script> tags, and data-bonbon-buy-now="PRODUCT_ID" / data-bonbon-add-to-cart="PRODUCT_ID" buttons.')->required(),
            'layout' => $schema->string()->description('Layout mode: "landing-blank" (default, full-width standalone without store header/footer), "landing" (full-width with store header/footer), or "default" (standard boxed CMS page).'),
            'meta_title' => $schema->string()->description('Optional SEO meta title.'),
            'meta_description' => $schema->string()->description('Optional SEO meta description.'),
            'meta_keywords' => $schema->string()->description('Optional SEO meta keywords.'),
            'ar_page_title' => $schema->string()->description('Optional Arabic-specific page title override.'),
            'ar_html_content' => $schema->string()->description('Optional Arabic-specific HTML content override.'),
            'ar_meta_title' => $schema->string()->description('Optional Arabic-specific SEO meta title override.'),
            'ar_meta_description' => $schema->string()->description('Optional Arabic-specific SEO meta description override.'),
            'en_page_title' => $schema->string()->description('Optional English-specific page title override.'),
            'en_html_content' => $schema->string()->description('Optional English-specific HTML content override.'),
            'en_meta_title' => $schema->string()->description('Optional English-specific SEO meta title override.'),
            'en_meta_description' => $schema->string()->description('Optional English-specific SEO meta description override.'),
        ];
    }
}
