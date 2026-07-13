<?php declare(strict_types=1);

namespace Frosh\AI\Response;

final readonly class TokenUsage
{
    public function __construct(
        public int $promptTokens = 0,
        public int $completionTokens = 0,
        public int $totalTokens = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $payload OpenAI-style usage object
     */
    public static function fromOpenAi(array $payload): self
    {
        $prompt = (int) ($payload['prompt_tokens'] ?? $payload['input_tokens'] ?? 0);
        $completion = (int) ($payload['completion_tokens'] ?? $payload['output_tokens'] ?? 0);
        $total = (int) ($payload['total_tokens'] ?? ($prompt + $completion));

        return new self($prompt, $completion, $total);
    }
}
