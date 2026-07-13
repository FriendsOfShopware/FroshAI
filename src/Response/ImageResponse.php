<?php declare(strict_types=1);

namespace Frosh\AI\Response;

final readonly class ImageResponse
{
    /**
     * @param list<GeneratedImage> $images
     * @param array<string, mixed> $raw provider payload
     */
    public function __construct(
        public array $images,
        public string $providerId,
        public string $model,
        public array $raw = [],
    ) {
    }

    public function first(): ?GeneratedImage
    {
        return $this->images[0] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->images === [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'provider' => $this->providerId,
            'model' => $this->model,
            'total' => \count($this->images),
            'images' => array_map(
                static fn (GeneratedImage $image): array => $image->toArray(),
                $this->images,
            ),
        ];
    }
}
