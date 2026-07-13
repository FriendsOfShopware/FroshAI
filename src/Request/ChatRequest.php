<?php declare(strict_types=1);

namespace Frosh\AI\Request;

use Frosh\AI\Enum\Capability;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Model\ModelPreference;

final readonly class ChatRequest
{
    /**
     * @param list<ChatMessage> $messages
     * @param array<string, mixed>|null $responseSchema JSON Schema for structured outputs
     * @param array<string, mixed> $metadata free-form context (feature id, product id, …) for logging
     */
    public function __construct(
        public array $messages,
        public ?string $model = null,
        public ?string $provider = null,
        public ModelPreference $preferences = new ModelPreference(),
        public Capability $capability = Capability::TextGeneration,
        public ?float $temperature = null,
        public ?int $maxTokens = null,
        public ?array $responseSchema = null,
        public int $candidateCount = 1,
        public array $metadata = [],
    ) {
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
