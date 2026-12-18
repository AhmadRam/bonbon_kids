<?php

namespace App\Mcp\Tools\CMS;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Webkul\CMS\Repositories\PageRepository;

#[Name('list_landing_pages')]
#[Description('List existing CMS and landing pages with their layouts, slugs, public URLs, and available translations.')]
class ListLandingPagesTool extends BaseLandingPageTool
{
    public function handle(Request $request, PageRepository $pageRepository): Response
    {
        if ($authError = $this->checkPermission('cms')) {
            return $authError;
        }

        $search = trim((string) $request->get('query', ''));
        $layout = trim((string) $request->get('layout', ''));
        $limit = max(1, min((int) $request->get('limit', 20), 50));
        $pageNumber = max(1, (int) $request->get('page', 1));

        $query = $pageRepository->getModel()->newQuery()
            ->with('translations')
            ->orderByDesc('id');

        if ($layout !== '') {
            $query->where('layout', $layout);
        }

        if ($search !== '') {
            $query->whereHas('translations', function ($q) use ($search) {
                $q->where('url_key', 'like', "%{$search}%")
                    ->orWhere('page_title', 'like', "%{$search}%");
            });
        }

        $paginator = $query->paginate($limit, ['*'], 'page', $pageNumber);

        $pages = collect($paginator->items())->map(function ($page) {
            $primaryTranslation = $page->translations->firstWhere('locale', app()->getLocale())
                ?? $page->translations->first();
            $slug = (string) ($primaryTranslation?->url_key ?? $page->url_key ?? '');

            return [
                'id' => $page->id,
                'layout' => $page->layout ?: 'default',
                'url_key' => $slug,
                'page_title' => $primaryTranslation?->page_title ?? $page->page_title,
                'landing_url' => $slug !== '' ? url('/lp/'.$slug) : null,
                'cms_url' => $slug !== '' ? url('/page/'.$slug) : null,
                'locales' => $page->translations->map(fn ($t) => [
                    'locale' => $t->locale,
                    'url_key' => $t->url_key,
                    'page_title' => $t->page_title,
                ])->values(),
                'updated_at' => $page->updated_at?->toIso8601String(),
            ];
        });

        return $this->successResponse('Landing pages retrieved successfully.', [
            'pages' => $pages,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Optional search term matching url_key or page_title.'),
            'layout' => $schema->string()->description('Optional filter by layout: default, landing, or landing-blank.'),
            'limit' => $schema->integer()->description('Max pages to return (default 20, max 50).'),
            'page' => $schema->integer()->description('Pagination page number.'),
        ];
    }
}
