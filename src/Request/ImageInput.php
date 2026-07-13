<?php declare(strict_types=1);

namespace Frosh\AI\Request;

/**
 * One source image for edit / multi-image flows (bytes or URL).
 * Prefer base64 for provider APIs; URL may be fetched by the transport if needed.
 */
final readonly class ImageInput
{
    public function __construct(
        public ?string $b64 = null,
        public ?string $url = null,
        public string $mimeType = 'image/png',
        public ?string $mediaId = null,
    ) {
        $hasB64 = $this->b64 !== null && $this->b64 !== '';
        $hasUrl = $this->url !== null && $this->url !== '';
        if (!$hasB64 && !$hasUrl) {
            throw new \InvalidArgumentException('ImageInput requires b64 or url.');
        }
    }

    public static function fromBase64(string $b64, string $mimeType = 'image/png', ?string $mediaId = null): self
    {
        $b64 = self::stripDataUriPrefix($b64);

        return new self(b64: $b64, mimeType: $mimeType, mediaId: $mediaId);
    }

    public static function fromUrl(string $url, string $mimeType = 'image/png'): self
    {
        return new self(url: $url, mimeType: $mimeType);
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $mime = isset($payload['mimeType']) && \is_string($payload['mimeType']) && $payload['mimeType'] !== ''
            ? $payload['mimeType']
            : 'image/png';
        $mediaId = isset($payload['mediaId']) && \is_string($payload['mediaId']) && $payload['mediaId'] !== ''
            ? $payload['mediaId']
            : null;

        if (isset($payload['b64']) && \is_string($payload['b64']) && $payload['b64'] !== '') {
            return self::fromBase64($payload['b64'], $mime, $mediaId);
        }
        if (isset($payload['b64Json']) && \is_string($payload['b64Json']) && $payload['b64Json'] !== '') {
            return self::fromBase64($payload['b64Json'], $mime, $mediaId);
        }
        if (isset($payload['dataUri']) && \is_string($payload['dataUri']) && $payload['dataUri'] !== '') {
            return self::fromDataUri($payload['dataUri'], $mediaId);
        }
        if (isset($payload['url']) && \is_string($payload['url']) && $payload['url'] !== '') {
            return self::fromUrl($payload['url'], $mime);
        }

        throw new \InvalidArgumentException('ImageInput array must include b64, b64Json, dataUri, or url.');
    }

    public static function fromDataUri(string $dataUri, ?string $mediaId = null): self
    {
        if (preg_match('#^data:([^;]+);base64,(.+)$#s', $dataUri, $m) === 1) {
            return self::fromBase64($m[2], $m[1], $mediaId);
        }

        return self::fromBase64(self::stripDataUriPrefix($dataUri), 'image/png', $mediaId);
    }

    public function hasBase64(): bool
    {
        return $this->b64 !== null && $this->b64 !== '';
    }

    public function hasUrl(): bool
    {
        return $this->url !== null && $this->url !== '';
    }

    public function extension(): string
    {
        return match (strtolower($this->mimeType)) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'png',
        };
    }

    /**
     * @return array{b64: ?string, url: ?string, mimeType: string, mediaId: ?string}
     */
    public function toPublicArray(): array
    {
        return [
            'b64' => $this->hasBase64() ? '[redacted]' : null,
            'url' => $this->url,
            'mimeType' => $this->mimeType,
            'mediaId' => $this->mediaId,
        ];
    }

    private static function stripDataUriPrefix(string $b64): string
    {
        if (str_contains($b64, ',')) {
            $parts = explode(',', $b64, 2);

            return $parts[1] ?? $b64;
        }

        return $b64;
    }
}
