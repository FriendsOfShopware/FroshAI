<?php declare(strict_types=1);

namespace Frosh\AI\Provider\OpenAi;

use Frosh\AI\Auth\ChatGptAuthService;
use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\FinishReason;
use Frosh\AI\Enum\MessageRole;
use Frosh\AI\Exception\ImageGenerationNotSupportedException;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use Frosh\AI\Response\TokenUsage;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * ChatGPT subscription client via Codex Responses backend.
 *
 * Matches openai/codex request shape:
 *  - stream: true (SSE)
 *  - tool_choice: "auto"
 *  - no temperature / max_output_tokens (not part of Codex ResponsesApiRequest)
 *
 * Base: https://chatgpt.com/backend-api/codex
 *
 * @see https://developers.openai.com/codex/auth
 */
final class ChatGptCodexClient implements LlmClientInterface
{
    public const DEFAULT_BASE_URL = 'https://chatgpt.com/backend-api/codex';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly ChatGptAuthService $authService,
        private readonly string $defaultModel = 'gpt-5.4',
        private readonly string $baseUrl = self::DEFAULT_BASE_URL,
        private readonly string $providerId = OpenAiProvider::ID,
    ) {
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $credentials = $this->authService->getValidCredentials();
        $model = $request->resolvedModel() ?? $this->defaultModel;
        $body = $this->buildBody($request, $model);
        $headers = $this->buildHeaders($credentials->accessToken, $credentials->accountId, $credentials->isFedramp);
        $url = rtrim($this->baseUrl, '/') . '/responses';

        $response = $this->request($url, $headers, $body);
        $status = $response->getStatusCode();
        $rawBody = $response->getContent(false);

        if ($status === 401) {
            $credentials = $this->authService->getValidCredentials(forceRefresh: true);
            $headers = $this->buildHeaders($credentials->accessToken, $credentials->accountId, $credentials->isFedramp);
            $response = $this->request($url, $headers, $body);
            $status = $response->getStatusCode();
            $rawBody = $response->getContent(false);
        }

        if ($status < 200 || $status >= 300) {
            throw new ProviderHttpException($this->providerId, $status, $rawBody);
        }

        return $this->mapStreamOrJson($rawBody, $model);
    }

    public function generateImage(ImageRequest $request): ImageResponse
    {
        throw new ImageGenerationNotSupportedException(
            $this->providerId,
            'ChatGPT device auth (Codex) has no Images API. Use OpenAiClient with an API key, or set an API key alongside device login.',
        );
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $body
     */
    private function request(string $url, array $headers, array $body): ResponseInterface
    {
        return $this->httpClient->request('POST', $url, [
            'headers' => $headers,
            'json' => $body,
            'timeout' => 180,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function buildHeaders(string $accessToken, ?string $accountId, bool $isFedramp): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $accessToken,
            'Content-Type' => 'application/json',
            // Codex always streams responses as SSE.
            'Accept' => 'text/event-stream',
            'OpenAI-Beta' => 'responses=experimental',
        ];

        if ($accountId !== null && $accountId !== '') {
            $headers['ChatGPT-Account-ID'] = $accountId;
        }

        if ($isFedramp) {
            $headers['X-OpenAI-Fedramp'] = 'true';
        }

        return $headers;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBody(ChatRequest $request, string $model): array
    {
        $instructions = '';
        $input = [];

        foreach ($request->messages as $message) {
            if ($message->role === MessageRole::System) {
                $instructions = trim($instructions . "\n\n" . $message->content);
                continue;
            }

            $input[] = $this->mapMessage($message);
        }

        // Align with openai/codex ResponsesApiRequest defaults (see codex-rs/core/src/client.rs).
        $body = [
            'model' => $model,
            'input' => $input,
            'tools' => [],
            'tool_choice' => 'auto',
            'parallel_tool_calls' => false,
            'store' => false,
            'stream' => true,
            'include' => ['reasoning.encrypted_content'],
        ];

        if ($instructions !== '') {
            $body['instructions'] = $instructions;
        }

        // Intentionally omit temperature / max_output_tokens — not accepted by Codex Responses.

        if ($request->responseSchema !== null) {
            $schema = $request->responseSchema['schema'] ?? $request->responseSchema;
            $body['text'] = [
                'format' => [
                    'type' => 'json_schema',
                    'name' => (string) ($request->responseSchema['name'] ?? 'response'),
                    'schema' => $schema,
                    'strict' => (bool) ($request->responseSchema['strict'] ?? true),
                ],
            ];
        }

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapMessage(ChatMessage $message): array
    {
        $role = match ($message->role) {
            MessageRole::Assistant => 'assistant',
            MessageRole::Tool => 'user',
            default => 'user',
        };

        $contentType = $role === 'assistant' ? 'output_text' : 'input_text';

        return [
            'type' => 'message',
            'role' => $role,
            'content' => [
                [
                    'type' => $contentType,
                    'text' => $message->content,
                ],
            ],
        ];
    }

    private function mapStreamOrJson(string $rawBody, string $fallbackModel): ChatResponse
    {
        $trimmed = trim($rawBody);

        // Non-stream JSON fallback (unlikely for Codex, but cheap to support).
        if ($trimmed !== '' && str_starts_with($trimmed, '{')) {
            try {
                /** @var array<string, mixed> $payload */
                $payload = json_decode($trimmed, true, 512, \JSON_THROW_ON_ERROR);

                return $this->mapResponse($payload, $fallbackModel);
            } catch (\JsonException) {
                // fall through to SSE parse
            }
        }

        return $this->mapSse($rawBody, $fallbackModel);
    }

    private function mapSse(string $rawBody, string $fallbackModel): ChatResponse
    {
        $text = '';
        /** @var array<string, mixed>|null $completed */
        $completed = null;
        $eventName = null;

        foreach (preg_split("/\r\n|\n|\r/", $rawBody) ?: [] as $line) {
            if (str_starts_with($line, 'event:')) {
                $eventName = trim(substr($line, 6));
                continue;
            }

            if (!str_starts_with($line, 'data:')) {
                continue;
            }

            $data = trim(substr($line, 5));
            if ($data === '' || $data === '[DONE]') {
                continue;
            }

            try {
                /** @var array<string, mixed> $payload */
                $payload = json_decode($data, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                continue;
            }

            $type = (string) ($payload['type'] ?? $eventName ?? '');

            if ($type === 'response.output_text.delta' || isset($payload['delta'])) {
                if (isset($payload['delta']) && \is_string($payload['delta'])) {
                    $text .= $payload['delta'];
                }
            }

            if ($type === 'response.completed' && isset($payload['response']) && \is_array($payload['response'])) {
                /** @var array<string, mixed> $completed */
                $completed = $payload['response'];
            }

            // Some gateways nest the full response under the root without wrapping.
            if ($type === 'response.completed' && isset($payload['output'])) {
                $completed = $payload;
            }
        }

        if ($completed !== null) {
            $mapped = $this->mapResponse($completed, $fallbackModel);
            if ($mapped->content === '' && $text !== '') {
                return new ChatResponse(
                    content: $text,
                    providerId: $mapped->providerId,
                    model: $mapped->model,
                    finishReason: $mapped->finishReason,
                    usage: $mapped->usage,
                    candidates: [$text],
                    raw: $mapped->raw,
                );
            }

            return $mapped;
        }

        return new ChatResponse(
            content: $text,
            providerId: $this->providerId,
            model: $fallbackModel,
            finishReason: FinishReason::Stop,
            usage: new TokenUsage(),
            candidates: $text !== '' ? [$text] : [],
            raw: ['sse' => true],
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function mapResponse(array $payload, string $fallbackModel): ChatResponse
    {
        $content = $this->extractText($payload);
        $model = (string) ($payload['model'] ?? $fallbackModel);
        $finish = FinishReason::Stop;

        $status = (string) ($payload['status'] ?? 'completed');
        if ($status === 'incomplete') {
            $finish = FinishReason::Length;
        }

        $usage = new TokenUsage();
        if (\is_array($payload['usage'] ?? null)) {
            $u = $payload['usage'];
            $prompt = (int) ($u['input_tokens'] ?? $u['prompt_tokens'] ?? 0);
            $completion = (int) ($u['output_tokens'] ?? $u['completion_tokens'] ?? 0);
            $total = (int) ($u['total_tokens'] ?? ($prompt + $completion));
            $usage = new TokenUsage($prompt, $completion, $total);
        }

        return new ChatResponse(
            content: $content,
            providerId: $this->providerId,
            model: $model,
            finishReason: $finish,
            usage: $usage,
            candidates: $content !== '' ? [$content] : [],
            raw: $payload,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function extractText(array $payload): string
    {
        if (isset($payload['output_text']) && \is_string($payload['output_text'])) {
            return $payload['output_text'];
        }

        $parts = [];
        $output = \is_array($payload['output'] ?? null) ? $payload['output'] : [];

        foreach ($output as $item) {
            if (!\is_array($item)) {
                continue;
            }

            $type = (string) ($item['type'] ?? '');
            if ($type === 'output_text' && isset($item['text'])) {
                $parts[] = (string) $item['text'];
                continue;
            }

            $content = \is_array($item['content'] ?? null) ? $item['content'] : [];
            foreach ($content as $block) {
                if (!\is_array($block)) {
                    continue;
                }
                $blockType = (string) ($block['type'] ?? '');
                if (\in_array($blockType, ['output_text', 'text'], true) && isset($block['text'])) {
                    $parts[] = (string) $block['text'];
                }
            }
        }

        return trim(implode('', $parts));
    }
}
