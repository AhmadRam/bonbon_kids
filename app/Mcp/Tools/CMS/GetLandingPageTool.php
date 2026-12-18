<?php

namespace App\Mcp\Tools\CMS;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Webkul\CMS\Repositories\PageRepository;

#[Name('get_landing_page')]
#[Description('Get complete metadata, HTML content, SEO fields, and all locale translations of a landing or CMS page by ID or url_key.')]
class GetLandingPageTool extends BaseLandingPageTool
{
    public function handle(Request $request, PageRepository $pageRepository): Response
    {
        if ($authError = $this->checkPermission('cms')) {
            return $authError;
        }

        $id = $request->get('id');
        $urlKey = $request->get('url_key');

        if (! $id && ! $urlKey) {
            return $this->errorResponse('Either page id or url_key must be provided.');
        }

        $page = $this->resolvePage($pageRepository, $id, $urlKey);

        if (! $page) {
            return $this->errorResponse('Landing page not found.');
        }

        $primaryTranslation = $page->translations->firstWhere('locale', app()->getLocale())
            ?? $page->translations->first();
        $slug = (string) ($primaryTranslation?->url_key ?? $page->url_key ?? '');

        return $this->successResponse('Landing page retrieved successfully.', [
            'page' => [
                'id' => $page->id,
                'layout' => $page->layout ?: 'default',
                'url_key' => $slug,
                'landing_url' => $slug !== '' ? url('/lp/'.$slug) : null,
                'cms_url' => $slug !== '' ? url('/page/'.$slug) : null,
                'channels' => $page->channels->pluck('id')->values(),
                'translations' => $page->translations->map(fn ($t) => [
                    'locale' => $t->locale,
                    'url_key' => $t->url_key,
                    'page_title' => $t->page_title,
                    'html_content' => $t->html_content,
                    'meta_title' => $t->meta_title,
                    'meta_description' => $t->meta_description,
                    'meta_keywords' => $t->meta_keywords,
                ])->values(),
                'created_at' => $page->created_at?->toIso8601String(),
                'updated_at' => $page->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The CMS/landing page ID.'),
            'url_key' => $schema->string()->description('The page URL slug (url_key).'),
        ];
    }
}
