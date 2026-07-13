<?php declare(strict_types=1);

namespace Frosh\AI\Media;

use Frosh\AI\Exception\AiException;
use Frosh\AI\Response\GeneratedImage;
use Shopware\Core\Content\Media\MediaService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Saves a generated/edited image into the Shopware media library (new media entity).
 */
final class GeneratedImageMediaPersister
{
    public function __construct(
        private readonly MediaService $mediaService,
    ) {
    }

    /**
     * @return array{mediaId: string, fileName: string}
     */
    public function persist(
        GeneratedImage $image,
        Context $context,
        ?string $fileName = null,
        string $folder = 'product',
        bool $private = false,
    ): array {
        $binary = $this->resolveBinary($image);
        $extension = $this->detectExtension($binary, $image);
        $mime = $this->mimeFromExtension($extension);
        $baseName = $fileName !== null && trim($fileName) !== ''
            ? $this->sanitizeFileName($fileName)
            : 'frosh-ai-' . Uuid::randomHex();

        // Strip extension if merchant included one
        $baseName = preg_replace('/\.(png|jpe?g|webp|gif)$/i', '', $baseName) ?? $baseName;

        $mediaId = $this->mediaService->saveFile(
            $binary,
            $extension,
            $mime,
            $baseName,
            $context,
            $folder,
            null,
            $private,
        );

        return [
            'mediaId' => $mediaId,
            'fileName' => $baseName . '.' . $extension,
        ];
    }

    private function resolveBinary(GeneratedImage $image): string
    {
        if ($image->hasBase64()) {
            $decoded = base64_decode((string) $image->b64Json, true);
            if ($decoded !== false && $decoded !== '') {
                return $decoded;
            }
        }

        if ($image->hasUrl()) {
            $data = @file_get_contents((string) $image->url);
            if (\is_string($data) && $data !== '') {
                return $data;
            }
        }

        throw new AiException('Cannot persist image: no base64 or downloadable URL.');
    }

    private function detectExtension(string $binary, GeneratedImage $image): string
    {
        if (str_starts_with($binary, "\x89PNG")) {
            return 'png';
        }
        if (str_starts_with($binary, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($binary, 'RIFF') && str_contains(substr($binary, 0, 16), 'WEBP')) {
            return 'webp';
        }
        if (str_starts_with($binary, 'GIF8')) {
            return 'gif';
        }

        // dataUri hint unused on GeneratedImage; default png
        unset($image);

        return 'png';
    }

    private function mimeFromExtension(string $extension): string
    {
        return match (strtolower($extension)) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/png',
        };
    }

    private function sanitizeFileName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/[^a-zA-Z0-9._-]+/', '-', $name) ?? 'frosh-ai-image';
        $name = trim($name, '.-_');

        return $name !== '' ? $name : 'frosh-ai-image';
    }
}
