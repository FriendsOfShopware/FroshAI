<?php declare(strict_types=1);

namespace Frosh\AI\Response;

use Frosh\AI\Enum\FinishReason;

final readonly class ChatResponse
{
    /**
     * @param list<string> $candidates
     * @param array<string, mixed> $raw provider payload for debugging / logging
     */
    public function __construct(
        public string $content,
        public string $providerId,
        public string $model,
        public FinishReason $finishReason = FinishReason::Stop,
        public TokenUsage $usage = new TokenUsage(),
        public array $candidates = [],
        public array $raw = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return trim($this->content) === '';
    }
}
