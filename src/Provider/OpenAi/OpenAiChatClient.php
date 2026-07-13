<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAi;

use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\FinishReason;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use Frosh\AI\Response\TokenUsage;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * OpenAI Chat Completions API client.
 *
 * Speaks the OpenAI-compatible protocol, so the same client works against
 * Azure OpenAI, OpenRouter, Ollama, LiteLLM, etc. when base URL + key differ.
 *
 * @see https://platform.openai.com/docs/api-reference/chat/create
 */
final class OpenAiChatClient implements LlmClientInterface
{
    public const PROVIDER_ID = 'openai';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly ?string $organization = null,
        private readonly string $defaultModel = 'gpt-4o',
        private readonly string $providerId = self::PROVIDER_ID,
    ) {
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $model = $request->resolvedModel() ?? $this->defaultModel;
        $body = $this->buildBody($request, $model);

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        // Some local OpenAI-compatible servers (Ollama) need no auth.
        if ($this->apiKey !== '' && $this->apiKey !== 'not-needed') {
            $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        }

        if ($this->organization !== null && $this->organization !== '') {
            $headers['OpenAI-Organization'] = $this->organization;
        }

        $url = rtrim($this->baseUrl, '/') . '/chat/completions';

        $response = $this->httpClient->request('POST', $url, [
            'headers' => $headers,
            'json' => $body,
            'timeout' => 120,
        ]);

        $status = $response->getStatusCode();
        $rawBody = $response->getContent(false);

        if ($status < 200 || $status >= 300) {
            throw new ProviderHttpException($this->providerId, $status, $rawBody);
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->toArray(false);

        return $this->mapResponse($payload, $model);
    }

    public function generateImage(ImageRequest $request): ImageResponse
    {
        return (new OpenAiImageClient(
            httpClient: $this->httpClient,
            apiKey: $this->apiKey,
            baseUrl: $this->baseUrl,
            organization: $this->organization,
            defaultModel: 'gpt-image-1',
            providerId: $this->providerId,
        ))->generateImage($request);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBody(ChatRequest $request, string $model): array
    {
        $body = [
            'model' => $model,
            'messages' => array_map(
                static fn (ChatMessage $message): array => $message->toArray(),
                $request->messages,
            ),
        ];

        if ($request->temperature !== null) {
            $body['temperature'] = $request->temperature;
        }

        if ($request->maxTokens !== null) {
            // Widely supported on OpenAI-compatible servers (Ollama, LM Studio, OpenRouter, …).
            $body['max_tokens'] = $request->maxTokens;
            // Some OpenAI models only honour max_completion_tokens.
            $body['max_completion_tokens'] = $request->maxTokens;
        }

        if ($request->candidateCount > 1) {
            $body['n'] = $request->candidateCount;
        }

        if ($request->responseSchema !== null) {
            $body['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => (string) ($request->responseSchema['name'] ?? 'response'),
                    'schema' => $request->responseSchema['schema'] ?? $request->responseSchema,
                    'strict' => (bool) ($request->responseSchema['strict'] ?? true),
                ],
            ];
        }

        // Qwen3 / many local "thinking" models: disable chain-of-thought so the
        // answer lands in message.content instead of only reasoning_content.
        // Harmless unknown keys are ignored by most other servers.
        $body['enable_thinking'] = false;
        $body['chat_template_kwargs'] = ['enable_thinking' => false];

        return $body;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function mapResponse(array $payload, string $fallbackModel): ChatResponse
    {
        $choices = \is_array($payload['choices'] ?? null) ? $payload['choices'] : [];
        $candidates = [];
        $primary = '';
        $finish = FinishReason::Unknown;

        foreach ($choices as $index => $choice) {
            if (!\is_array($choice)) {
                continue;
            }

            $message = \is_array($choice['message'] ?? null) ? $choice['message'] : [];
            $content = $this->extractMessageText($message);
            $candidates[] = $content;

            if ($index === 0) {
                $primary = $content;
                $finish = FinishReason::fromProvider(
                    isset($choice['finish_reason']) ? (string) $choice['finish_reason'] : null,
                );
            }
        }

        $usage = \is_array($payload['usage'] ?? null)
            ? TokenUsage::fromOpenAi($payload['usage'])
            : new TokenUsage();

        $model = (string) ($payload['model'] ?? $fallbackModel);

        return new ChatResponse(
            content: $primary,
            providerId: $this->providerId,
            model: $model,
            finishReason: $finish,
            usage: $usage,
            candidates: $candidates,
            raw: $payload,
        );
    }

    /**
     * Normalise assistant text from OpenAI-compatible variants:
     * - string content
     * - multipart content arrays [{type,text}, …]
     * - reasoning models that only fill reasoning_content (Qwen3, DeepSeek-R1, …)
     *
     * @param array<string, mixed> $message
     */
    private function extractMessageText(array $message): string
    {
        $content = $message['content'] ?? null;

        if (\is_string($content) && trim($content) !== '') {
            return $content;
        }

        if (\is_array($content)) {
            $parts = [];
            foreach ($content as $part) {
                if (\is_string($part) && trim($part) !== '') {
                    $parts[] = $part;
                    continue;
                }
                if (!\is_array($part)) {
                    continue;
                }
                $text = $part['text'] ?? $part['content'] ?? null;
                if (\is_string($text) && trim($text) !== '') {
                    $parts[] = $text;
                }
            }
            if ($parts !== []) {
                return implode("\n", $parts);
            }
        }

        // Reasoning / "thinking" models often leave content empty and put the
        // draft in reasoning_content until the thought budget finishes.
        foreach (['reasoning_content', 'reasoning', 'refusal'] as $key) {
            $alt = $message[$key] ?? null;
            if (\is_string($alt) && trim($alt) !== '') {
                return $this->stripReasoningPreamble($alt);
            }
        }

        return \is_string($content) ? $content : '';
    }

    /**
     * Best-effort: if the model dumped chain-of-thought into reasoning_content,
     * prefer a trailing HTML block or the text after common "answer" markers.
     */
    private function stripReasoningPreamble(string $text): string
    {
        $text = trim($text);

        if (preg_match_all('/<(?:p|ul|ol|h[2-4])\b[\s\S]*$/i', $text, $matches) && $matches[0] !== []) {
            return trim((string) end($matches[0]));
        }

        foreach ([
            '/(?:final answer|final html|product description)\s*:\s*/i',
            '/<\/think>\s*/i',
        ] as $pattern) {
            if (preg_match($pattern, $text, $m, \PREG_OFFSET_CAPTURE) === 1) {
                $offset = $m[0][1] + \strlen($m[0][0]);

                return trim(substr($text, $offset));
            }
        }

        return $text;
    }
}
