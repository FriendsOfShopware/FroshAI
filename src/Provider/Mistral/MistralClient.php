<?php declare(strict_types=1);

namespace Frosh\AI\Provider\Mistral;

use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Exception\ImageGenerationNotSupportedException;
use Frosh\AI\Provider\OpenAi\OpenAiChatClient;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Mistral Chat Completions client.
 *
 * Mistral exposes an OpenAI-compatible API, so chat is delegated to
 * {@see OpenAiChatClient} pointed at the Mistral base URL. Mistral text
 * models do not generate images.
 *
 * @see https://docs.mistral.ai/api/
 */
final class MistralClient implements LlmClientInterface
{
    private readonly OpenAiChatClient $chatClient;

    public function __construct(
        HttpClientInterface $httpClient,
        string $apiKey,
        string $baseUrl = MistralProvider::DEFAULT_BASE_URL,
        string $defaultModel = MistralProvider::DEFAULT_MODEL,
        private readonly string $providerId = MistralProvider::ID,
    ) {
        $this->chatClient = new OpenAiChatClient(
            httpClient: $httpClient,
            apiKey: $apiKey,
            baseUrl: $baseUrl,
            organization: null,
            defaultModel: $defaultModel,
            providerId: $providerId,
        );
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        return $this->chatClient->chat($request);
    }

    public function generateImage(ImageRequest $request): ImageResponse
    {
        throw new ImageGenerationNotSupportedException(
            $this->providerId,
            'Mistral text models do not generate images. Use OpenAI or Gemini for image features.',
        );
    }
}
