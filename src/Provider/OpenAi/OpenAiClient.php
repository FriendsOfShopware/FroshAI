<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAi;

use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Exception\ImageGenerationNotSupportedException;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;

/**
 * Combines chat transport with optional Images API client.
 *
 * Chat may use API-key Completions or ChatGPT Codex; images always need the Images API
 * (API key / compatible host) — not the Codex subscription backend.
 */
final class OpenAiClient implements LlmClientInterface
{
    public function __construct(
        private readonly LlmClientInterface $chatClient,
        private readonly ?OpenAiImageClient $imageClient = null,
        private readonly string $providerId = OpenAiProvider::ID,
    ) {
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        return $this->chatClient->chat($request);
    }

    public function generateImage(ImageRequest $request): ImageResponse
    {
        if ($this->imageClient === null) {
            throw new ImageGenerationNotSupportedException(
                $this->providerId,
                'Configure an OpenAI API key (Images API). ChatGPT device login alone cannot generate images.',
            );
        }

        return $this->imageClient->generateImage($request);
    }
}
