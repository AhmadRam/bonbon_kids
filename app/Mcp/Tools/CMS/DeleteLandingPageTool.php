<?php

namespace App\Mcp\Tools\CMS;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Event;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Webkul\CMS\Repositories\PageRepository;

#[Name('delete_landing_page')]
#[Description('Delete a landing or CMS page by ID or url_key and purge its full-page cache.')]
class DeleteLandingPageTool extends BaseLandingPageTool
{
    public function handle(Request $request, PageRepository $pageRepository): Response
    {
        if ($authError = $this->checkPermission('cms.delete')) {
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

        $slugs = $page->translations->pluck('url_key')->filter()->all();
        $deletedId = $page->id;

        Event::dispatch('cms.page.delete.before', $deletedId);

        $pageRepository->delete($deletedId);

        Event::dispatch('cms.page.delete.after', $deletedId);

        $this->forgetPageCache($slugs);

        return $this->successResponse('Landing page deleted successfully.', [
            'deleted_id' => $deletedId,
            'deleted_slugs' => $slugs,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The page ID to delete.'),
            'url_key' => $schema->string()->description('The page URL slug to delete.'),
        ];
    }
}
