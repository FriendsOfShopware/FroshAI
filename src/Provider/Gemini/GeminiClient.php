<?php declare(strict_types=1);

namespace Frosh\AI\Provider\Gemini;

use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\FinishReason;
use Frosh\AI\Enum\MessageRole;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\GeneratedImage;
use Frosh\AI\Response\ImageResponse;
use Frosh\AI\Response\TokenUsage;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google Gemini Generative Language API client.
 *
 * - Chat: POST …/models/{model}:generateContent
 * - Images: generateContent with responseModalities IMAGE (gemini-*-image),
 *   or Imagen :predict for imagen-* models
 *
 * @see https://ai.google.dev/api/generate-content
 * @see https://ai.google.dev/gemini-api/docs/image-generation
 */
final class GeminiClient implements LlmClientInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
        private readonly string $baseUrl = GeminiProvider::DEFAULT_BASE_URL,
        private readonly string $defaultTextModel = GeminiProvider::DEFAULT_TEXT_MODEL,
        private readonly string $defaultImageModel = GeminiProvider::DEFAULT_IMAGE_MODEL,
        private readonly string $providerId = GeminiProvider::ID,
    ) {
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $model = $request->resolvedModel() ?? $this->defaultTextModel;
        $body = $this->buildChatBody($request);

        $payload = $this->postJson($this->modelActionUrl($model, 'generateContent'), $body, 120);

        return $this->mapChatResponse($payload, $model);
    }

    public function generateImage(ImageRequest $request): ImageResponse
    {
        $model = $request->resolvedModel() ?? $this->defaultImageModel;

        if ($request->isEdit()) {
            if ($this->isImagenModel($model)) {
                throw new \Frosh\AI\Exception\ImageEditNotSupportedException(
                    $this->providerId,
                    'Imagen predict does not support image+instruction edit. Use a native Gemini image model (e.g. gemini-2.5-flash-image).',
                );
            }

            return $this->generateNativeImage($request, $model);
        }

        if ($this->isImagenModel($model)) {
            return $this->generateImagen($request, $model);
        }

        return $this->generateNativeImage($request, $model);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildChatBody(ChatRequest $request): array
    {
        $systemParts = [];
        $contents = [];

        foreach ($request->messages as $message) {
            if ($message->role === MessageRole::System) {
                $text = trim($message->content);
                if ($text !== '') {
                    $systemParts[] = ['text' => $text];
                }
                continue;
            }

            $role = $message->role === MessageRole::Assistant ? 'model' : 'user';
            $contents[] = [
                'role' => $role,
                'parts' => [['text' => $message->content]],
            ];
        }

        // Gemini requires at least one user turn.
        if ($contents === []) {
            $contents[] = [
                'role' => 'user',
                'parts' => [['text' => 'Hello']],
            ];
        }

        $body = ['contents' => $contents];

        if ($systemParts !== []) {
            $body['system_instruction'] = ['parts' => $systemParts];
        }

        $generationConfig = [];
        if ($request->temperature !== null) {
            $generationConfig['temperature'] = $request->temperature;
        }
        if ($request->maxTokens !== null) {
            $generationConfig['maxOutputTokens'] = $request->maxTokens;
        }
        if ($request->candidateCount > 1) {
            $generationConfig['candidateCount'] = min(8, $request->candidateCount);
        }
        if ($request->responseSchema !== null) {
            $generationConfig['responseMimeType'] = 'application/json';
            $schema = $request->responseSchema['schema'] ?? $request->responseSchema;
            if (\is_array($schema)) {
                $generationConfig['responseSchema'] = $schema;
            }
        }

        if ($generationConfig !== []) {
            $body['generationConfig'] = $generationConfig;
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function mapChatResponse(array $payload, string $fallbackModel): ChatResponse
    {
        $candidates = \is_array($payload['candidates'] ?? null) ? $payload['candidates'] : [];
        $texts = [];
        $finish = FinishReason::Unknown;

        foreach ($candidates as $index => $candidate) {
            if (!\is_array($candidate)) {
                continue;
            }
            $content = \is_array($candidate['content'] ?? null) ? $candidate['content'] : [];
            $parts = \is_array($content['parts'] ?? null) ? $content['parts'] : [];
            $chunk = $this->extractTextParts($parts);
            $texts[] = $chunk;
            if ($index === 0) {
                $finish = $this->mapFinishReason(
                    isset($candidate['finishReason']) ? (string) $candidate['finishReason'] : null,
                );
            }
        }

        $primary = $texts[0] ?? '';
        $usageMeta = \is_array($payload['usageMetadata'] ?? null) ? $payload['usageMetadata'] : [];
        $prompt = (int) ($usageMeta['promptTokenCount'] ?? 0);
        $completion = (int) ($usageMeta['candidatesTokenCount'] ?? $usageMeta['totalTokenCount'] ?? 0);
        if (isset($usageMeta['candidatesTokenCount'])) {
            $completion = (int) $usageMeta['candidatesTokenCount'];
        } elseif (isset($usageMeta['totalTokenCount'])) {
            $completion = max(0, (int) $usageMeta['totalTokenCount'] - $prompt);
        }
        $total = (int) ($usageMeta['totalTokenCount'] ?? ($prompt + $completion));

        $modelVersion = (string) ($payload['modelVersion'] ?? $fallbackModel);

        return new ChatResponse(
            content: $primary,
            providerId: $this->providerId,
            model: $modelVersion !== '' ? $modelVersion : $fallbackModel,
            finishReason: $finish,
            usage: new TokenUsage($prompt, $completion, $total),
            candidates: $texts,
            raw: $payload,
        );
    }

    private function generateNativeImage(ImageRequest $request, string $model): ImageResponse
    {
        $parts = [];

        foreach ($request->sourceImages as $source) {
            $b64 = $this->resolveSourceBase64($source);
            $parts[] = [
                'inlineData' => [
                    'mimeType' => $source->mimeType !== '' ? $source->mimeType : 'image/png',
                    'data' => $b64,
                ],
            ];
        }

        $parts[] = ['text' => $request->prompt];

        $body = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => [
                // Native Gemini image models (e.g. gemini-2.5-flash-image / Nano Banana).
                'responseModalities' => ['TEXT', 'IMAGE'],
            ],
        ];

        $payload = $this->postJson($this->modelActionUrl($model, 'generateContent'), $body, 180);
        $images = $this->extractInlineImages($payload);

        if ($images === []) {
            throw new ProviderHttpException(
                $this->providerId,
                502,
                'Gemini returned no image data. Try an image-capable model (e.g. gemini-2.5-flash-image) or check API access.',
            );
        }

        return new ImageResponse(
            images: $images,
            providerId: $this->providerId,
            model: $model,
            raw: $payload,
        );
    }

    private function resolveSourceBase64(\Frosh\AI\Request\ImageInput $source): string
    {
        if ($source->hasBase64()) {
            return (string) $source->b64;
        }

        if ($source->hasUrl()) {
            $response = $this->httpClient->request('GET', (string) $source->url, [
                'timeout' => 60,
            ]);
            $status = $response->getStatusCode();
            $binary = $response->getContent(false);
            if ($status < 200 || $status >= 300 || $binary === '') {
                throw new ProviderHttpException(
                    $this->providerId,
                    $status,
                    'Could not download source image for edit.',
                );
            }

            return base64_encode($binary);
        }

        throw new ProviderHttpException($this->providerId, 400, 'Source image has no b64 or url.');
    }

    private function generateImagen(ImageRequest $request, string $model): ImageResponse
    {
        $n = max(1, min(4, $request->count));
        $body = [
            'instances' => [
                ['prompt' => $request->prompt],
            ],
            'parameters' => [
                'sampleCount' => $n,
                'aspectRatio' => $this->mapAspectRatio($request->size),
            ],
        ];

        $payload = $this->postJson($this->modelActionUrl($model, 'predict'), $body, 180);
        $images = [];

        $predictions = \is_array($payload['predictions'] ?? null) ? $payload['predictions'] : [];
        foreach ($predictions as $prediction) {
            if (!\is_array($prediction)) {
                continue;
            }
            $b64 = $prediction['bytesBase64Encoded']
                ?? $prediction['image']['bytesBase64Encoded']
                ?? null;
            if (!\is_string($b64) || $b64 === '') {
                continue;
            }
            $images[] = new GeneratedImage(b64Json: $b64);
        }

        // Some responses nest under generatedImages
        if ($images === [] && \is_array($payload['generatedImages'] ?? null)) {
            foreach ($payload['generatedImages'] as $item) {
                if (!\is_array($item)) {
                    continue;
                }
                $b64 = $item['image']['imageBytes'] ?? $item['bytesBase64Encoded'] ?? null;
                if (\is_string($b64) && $b64 !== '') {
                    $images[] = new GeneratedImage(b64Json: $b64);
                }
            }
        }

        if ($images === []) {
            throw new ProviderHttpException(
                $this->providerId,
                502,
                'Imagen returned no image data. Check model id and API access for image generation.',
            );
        }

        return new ImageResponse(
            images: $images,
            providerId: $this->providerId,
            model: $model,
            raw: $payload,
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<GeneratedImage>
     */
    private function extractInlineImages(array $payload): array
    {
        $images = [];
        $candidates = \is_array($payload['candidates'] ?? null) ? $payload['candidates'] : [];

        foreach ($candidates as $candidate) {
            if (!\is_array($candidate)) {
                continue;
            }
            $content = \is_array($candidate['content'] ?? null) ? $candidate['content'] : [];
            $parts = \is_array($content['parts'] ?? null) ? $content['parts'] : [];
            foreach ($parts as $part) {
                if (!\is_array($part)) {
                    continue;
                }
                $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                if (!\is_array($inline)) {
                    continue;
                }
                $data = $inline['data'] ?? null;
                if (!\is_string($data) || $data === '') {
                    continue;
                }
                $images[] = new GeneratedImage(b64Json: $data);
            }
        }

        return $images;
    }

    /**
     * @param list<mixed> $parts
     */
    private function extractTextParts(array $parts): string
    {
        $chunks = [];
        foreach ($parts as $part) {
            if (!\is_array($part)) {
                continue;
            }
            $text = $part['text'] ?? null;
            if (\is_string($text) && trim($text) !== '') {
                $chunks[] = $text;
            }
        }

        return implode("\n", $chunks);
    }

    private function mapFinishReason(?string $reason): FinishReason
    {
        return match (strtoupper((string) $reason)) {
            'STOP' => FinishReason::Stop,
            'MAX_TOKENS' => FinishReason::Length,
            'SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT' => FinishReason::ContentFilter,
            default => FinishReason::fromProvider($reason),
        };
    }

    private function isImagenModel(string $model): bool
    {
        $lower = strtolower($model);

        return str_starts_with($lower, 'imagen')
            || str_contains($lower, 'imagen-');
    }

    private function mapAspectRatio(string $size): string
    {
        $normalized = strtolower(str_replace(' ', '', $size));

        return match ($normalized) {
            '1792x1024', '1536x864', '1344x768' => '16:9',
            '1024x1792', '864x1536', '768x1344' => '9:16',
            '1024x768', '1152x896' => '4:3',
            '768x1024', '896x1152' => '3:4',
            default => '1:1',
        };
    }

    private function modelActionUrl(string $model, string $action): string
    {
        $model = ltrim($model, '/');
        if (!str_starts_with($model, 'models/')) {
            $model = 'models/' . $model;
        }

        return rtrim($this->baseUrl, '/') . '/' . $model . ':' . $action;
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
                'x-goog-api-key' => $this->apiKey,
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
