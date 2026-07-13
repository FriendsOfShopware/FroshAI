<?php declare(strict_types=1);

namespace Frosh\AI\Request;

use Frosh\AI\Enum\Capability;
use Frosh\AI\Model\ModelPreference;

/**
 * Image generation or edit request.
 *
 * - Generate: prompt only (text → image)
 * - Edit: one or more {@see ImageInput} sources + instruction prompt (image+text → image)
 */
final readonly class ImageRequest
{
    public const FORMAT_URL = 'url';

    public const FORMAT_B64 = 'b64_json';

    public const MODE_GENERATE = 'generate';

    public const MODE_EDIT = 'edit';

    /**
     * @param list<ImageInput> $sourceImages source images for edit (empty = pure generation)
     * @param array<string, mixed> $metadata free-form context for logging
     */
    public function __construct(
        public string $prompt,
        public ?string $model = null,
        public ?string $provider = null,
        public ModelPreference $preferences = new ModelPreference(),
        public Capability $capability = Capability::ImageGeneration,
        public int $count = 1,
        public string $size = '1024x1024',
        public ?string $quality = null,
        public string $responseFormat = self::FORMAT_B64,
        public array $sourceImages = [],
        public ?ImageInput $mask = null,
        public array $metadata = [],
    ) {
        if ($this->capability !== Capability::ImageGeneration) {
            throw new \InvalidArgumentException('ImageRequest capability must be image_generation.');
        }
    }

    public function isEdit(): bool
    {
        return $this->sourceImages !== [];
    }

    public function mode(): string
    {
        return $this->isEdit() ? self::MODE_EDIT : self::MODE_GENERATE;
    }

    public function resolvedModel(): ?string
    {
        if ($this->model !== null && $this->model !== '') {
            return $this->model;
        }

        return $this->preferences->entries[0]['model'] ?? null;
    }

    public function resolvedProvider(): ?string
    {
        if ($this->provider !== null && $this->provider !== '') {
            return $this->provider;
        }

        return $this->preferences->entries[0]['provider'] ?? null;
    }
}
