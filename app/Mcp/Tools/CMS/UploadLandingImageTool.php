<?php

namespace App\Mcp\Tools\CMS;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('upload_landing_image')]
#[Description('Upload a raster image (JPEG, PNG, WebP, or GIF, max 5MB) from base64 data or a public image URL into public storage for use in landing pages.')]
class UploadLandingImageTool extends BaseLandingPageTool
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * @var array<string, string>
     */
    private const MIME_EXTENSION_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public function handle(Request $request): Response
    {
        if ($authError = $this->checkPermission('cms.create')) {
            return $authError;
        }

        $base64Data = trim((string) $request->get('base64_data', ''));
        $sourceUrl = trim((string) $request->get('source_url', ''));
        $requestedName = trim((string) $request->get('filename', ''));

        if ($base64Data === '' && $sourceUrl === '') {
            return $this->errorResponse('Either base64_data or source_url must be provided.');
        }

        $bytes = null;

        if ($base64Data !== '') {
            if (preg_match('/^data:[^;]+;base64,(.+)$/s', $base64Data, $matches)) {
                $base64Data = $matches[1];
            }

            $decoded = base64_decode(preg_replace('/\s+/', '', $base64Data), true);

            if ($decoded === false || $decoded === '') {
                return $this->errorResponse('Invalid base64_data provided.');
            }

            $bytes = $decoded;
        } else {
            if (! $this->isSafePublicHttpUrl($sourceUrl)) {
                return $this->errorResponse('Invalid or disallowed source_url. Must be a public http:// or https:// URL.');
            }

            try {
                $httpResponse = Http::timeout(15)->get($sourceUrl);
            } catch (\Throwable $e) {
                return $this->errorResponse("Failed to download image from source_url: {$e->getMessage()}");
            }

            if (! $httpResponse->successful()) {
                return $this->errorResponse("Failed to download image: HTTP {$httpResponse->status()}.");
            }

            $bytes = $httpResponse->body();
        }

        $sizeBytes = strlen((string) $bytes);

        if ($sizeBytes === 0) {
            return $this->errorResponse('Image payload is empty.');
        }

        if ($sizeBytes > self::MAX_BYTES) {
            return $this->errorResponse('Image exceeds maximum allowed size of 5 MB.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->buffer($bytes);

        if (! isset(self::MIME_EXTENSION_MAP[$mimeType])) {
            return $this->errorResponse("Unsupported image MIME type [{$mimeType}]. Allowed: JPEG, PNG, WebP, GIF.");
        }

        $ext = self::MIME_EXTENSION_MAP[$mimeType];
        $baseName = $requestedName !== '' ? Str::slug(pathinfo($requestedName, PATHINFO_FILENAME)) : 'lp-image';
        if ($baseName === '') {
            $baseName = 'lp-image';
        }

        $uniqueName = $baseName.'-'.Str::lower(Str::random(6)).'.'.$ext;
        $relativePath = 'landing-pages/'.$uniqueName;

        Storage::disk('public')->put($relativePath, $bytes);

        $publicUrl = rtrim((string) config('app.url'), '/').'/storage/'.$relativePath;

        return $this->successResponse('Landing page image uploaded successfully.', [
            'filename' => $uniqueName,
            'path' => $relativePath,
            'url' => $publicUrl,
            'mime_type' => $mimeType,
            'size_bytes' => $sizeBytes,
        ]);
    }

    /**
     * Validate that URL uses HTTP/HTTPS and resolves only to public non-reserved IP addresses.
     */
    protected function isSafePublicHttpUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        $ips = @gethostbynamel($host);

        if (! is_array($ips) || empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'base64_data' => $schema->string()->description('Base64-encoded image string or data URI (data:image/png;base64,...).'),
            'source_url' => $schema->string()->description('Public http:// or https:// URL of an image to download into store storage.'),
            'filename' => $schema->string()->description('Optional friendly filename slug without extension (e.g. "hero-banner").'),
        ];
    }
}
