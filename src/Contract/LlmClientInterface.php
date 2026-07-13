<?php declare(strict_types=1);

namespace Frosh\AI\Contract;

use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;

/**
 * Provider-agnostic LLM transport.
 *
 * Implementations map our value objects onto vendor APIs
 * (OpenAI Chat Completions, Images, Anthropic Messages, …).
 */
interface LlmClientInterface
{
    public function chat(ChatRequest $request): ChatResponse;

    /**
     * Generate images from a text prompt.
     *
     * @throws \Frosh\AI\Exception\ImageGenerationNotSupportedException
     * @throws \Frosh\AI\Exception\ProviderHttpException
     */
    public function generateImage(ImageRequest $request): ImageResponse;
}
