<?php declare(strict_types=1);

namespace Frosh\AI\Response;

/**
 * One generated image (URL and/or base64 payload).
 */
final readonly class GeneratedImage
{
    public function __construct(
        public ?string $url = null,
        public ?string $b64Json = null,
        public ?string $revisedPrompt = null,
    ) {
    }

    public function hasUrl(): bool
    {
        return $this->url !== null && $this->url !== '';
    }

    public function hasBase64(): bool
    {
        return $this->b64Json !== null && $this->b64Json !== '';
    }

    /**
     * data: URI when base64 is present (for admin preview / media import).
     */
    public function dataUri(string $mime = 'image/png'): ?string
    {
        if (!$this->hasBase64()) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . $this->b64Json;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'b64Json' => $this->b64Json,
            'revisedPrompt' => $this->revisedPrompt,
            'dataUri' => $this->dataUri(),
        ];
    }
}
