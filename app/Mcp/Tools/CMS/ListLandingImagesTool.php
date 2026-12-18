<?php

namespace App\Mcp\Tools\CMS;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Storage;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('list_landing_images')]
#[Description('List uploaded custom images stored in public/storage/landing-pages/ along with their public URLs.')]
class ListLandingImagesTool extends BaseLandingPageTool
{
    public function handle(Request $request): Response
    {
        if ($authError = $this->checkPermission('cms')) {
            return $authError;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists('landing-pages')) {
            return $this->successResponse('No landing page images uploaded yet.', ['images' => []]);
        }

        $baseUrl = rtrim((string) config('app.url'), '/');

        $images = collect($disk->files('landing-pages'))
            ->map(function (string $path) use ($disk, $baseUrl) {
                return [
                    'filename' => basename($path),
                    'path' => $path,
                    'url' => $baseUrl.'/storage/'.$path,
                    'size_bytes' => $disk->size($path),
                    'last_modified' => date('c', $disk->lastModified($path)),
                ];
            })
            ->values();

        return $this->successResponse('Landing page images retrieved successfully.', [
            'count' => $images->count(),
            'images' => $images,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
