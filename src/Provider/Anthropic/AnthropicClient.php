<?php declare(strict_types=1);

namespace Frosh\AI\Provider\Anthropic;

use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\FinishReason;
use Frosh\AI\Enum\MessageRole;
use Frosh\AI\Exception\ImageGenerationNotSupportedException;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use Frosh\AI\Response\TokenUsage;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Anthropic Messages API client.
 *
 * - Chat: POST {baseUrl}/v1/messages
 * - Structured output: forced tool use (`structured_output` tool with the JSON
 *   schema as input_schema); the tool_use block's input is returned as JSON.
 * - Images: not supported by Claude.
 *
 * @see https://docs.anthropic.com/en/api/messages
 */
final class AnthropicClient implements LlmClientInterface
{
    public const API_VERSION = '2023-06-01';

    private const DEFAULT_MAX_TOKENS = 4096;

    private const STRUCTURED_OUTPUT_TOOL = 'structured_output';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
        private readonly string $baseUrl = AnthropicProvider::DEFAULT_BASE_URL,
        private readonly string $defaultTextModel = AnthropicProvider::DEFAULT_TEXT_MODEL,
        private readonly string $providerId = AnthropicProvider::ID,
    ) {
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $model = $request->resolvedModel() ?? $this->defaultTextModel;
        $body = $this->buildChatBody($request, $model);

        $payload = $this->postJson(rtrim($this->baseUrl, '/') . '/v1/messages', $body, 120);

        return $this->mapChatResponse($payload, $model);
    }

    public function generateImage(ImageRequest $request): ImageResponse
    {
        throw new ImageGenerationNotSupportedException(
            $this->providerId,
            'Claude models do not generate images. Use OpenAI or Gemini for image features.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function buildChatBody(ChatRequest $request, string $model): array
    {
        $systemParts = [];
        $messages = [];

        foreach ($request->messages as $message) {
            if ($message->role === MessageRole::System) {
                $text = trim($message->content);
                if ($text !== '') {
                    $systemParts[] = $text;
                }
                continue;
            }

            $messages[] = [
                'role' => $message->role === MessageRole::Assistant ? 'assistant' : 'user',
                'content' => $message->content,
            ];
        }

        // Anthropic requires at least one message.
        if ($messages === []) {
            $messages[] = [
                'role' => 'user',
                'content' => 'Hello',
            ];
        }

        $body = [
            'model' => $model,
            // max_tokens is REQUIRED by the Messages API.
            'max_tokens' => $request->maxTokens ?? self::DEFAULT_MAX_TOKENS,
            'messages' => $messages,
        ];

        if ($systemParts !== []) {
            $body['system'] = implode("\n\n", $systemParts);
        }

        if ($request->temperature !== null) {
            $body['temperature'] = $request->temperature;
        }

        if ($request->responseSchema !== null) {
            $schema = $request->responseSchema['schema'] ?? $request->responseSchema;
            if (\is_array($schema)) {
                // Structured output via forced tool use: Claude returns the
                // document as the tool_use input, guaranteed to match the schema.
                $body['tools'] = [
                    [
                        'name' => self::STRUCTURED_OUTPUT_TOOL,
                        'description' => 'Return the response as structured JSON matching the given schema.',
                        'input_schema' => $schema,
                    ],
                ];
                $body['tool_choice'] = [
                    'type' => 'tool',
                    'name' => self::STRUCTURED_OUTPUT_TOOL,
                ];
            }
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function mapChatResponse(array $payload, string $fallbackModel): ChatResponse
    {
        $contentBlocks = \is_array($payload['content'] ?? null) ? $payload['content'] : [];
        $texts = [];
        $structured = null;

        foreach ($contentBlocks as $block) {
            if (!\is_array($block)) {
                continue;
            }
            $type = $block['type'] ?? null;
            if ($type === 'text') {
                $text = $block['text'] ?? null;
                if (\is_string($text) && trim($text) !== '') {
                    $texts[] = $text;
                }
                continue;
            }
            if ($type === 'tool_use'
                && ($block['name'] ?? null) === self::STRUCTURED_OUTPUT_TOOL
                && isset($block['input'])
            ) {
                $structured = json_encode($block['input'], \JSON_THROW_ON_ERROR);
            }
        }

        $primary = $structured ?? implode("\n", $texts);

        $usage = \is_array($payload['usage'] ?? null) ? $payload['usage'] : [];
        $prompt = (int) ($usage['input_tokens'] ?? 0);
        $completion = (int) ($usage['output_tokens'] ?? 0);

        $modelVersion = (string) ($payload['model'] ?? $fallbackModel);

        return new ChatResponse(
            content: $primary,
            providerId: $this->providerId,
            model: $modelVersion !== '' ? $modelVersion : $fallbackModel,
            finishReason: $this->mapFinishReason(
                isset($payload['stop_reason']) ? (string) $payload['stop_reason'] : null,
            ),
            usage: new TokenUsage($prompt, $completion, $prompt + $completion),
            candidates: $structured !== null ? [$structured] : $texts,
            raw: $payload,
        );
    }

    private function mapFinishReason(?string $reason): FinishReason
    {
        return match ((string) $reason) {
            'end_turn', 'stop_sequence' => FinishReason::Stop,
            'max_tokens' => FinishReason::Length,
            'tool_use' => FinishReason::ToolCalls,
            'refusal' => FinishReason::ContentFilter,
            default => FinishReason::fromProvider($reason),
        };
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function postJson(string $url, array $body, int $timeout): array
    {
        $response = $this->httpClient->request('POST', $url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'x-api-key' => $this->apiKey,
                'anthropic-version' => self::API_VERSION,
            ],
            'json' => $body,
            'timeout' => $timeout,
        ]);

        $status = $response->getStatusCode();
        $rawBody = $response->getContent(false);

        if ($status < 200 || $status >= 300) {
            throw new ProviderHttpException($this->providerId, $status, $rawBody);
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->toArray(false);

        return $payload;
    }
}
