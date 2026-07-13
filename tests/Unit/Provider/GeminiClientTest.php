<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Enum\FinishReason;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Provider\Gemini\GeminiClient;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GeminiClientTest extends TestCase
{
    public function testChatMapsGenerateContentResponse(): void
    {
        $mock = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            static::assertSame('POST', $method);
            static::assertStringContainsString('models/gemini-2.5-flash:generateContent', $url);
            $headers = $options['normalized_headers']['x-goog-api-key']
                ?? $options['headers']['x-goog-api-key']
                ?? null;
            if (\is_array($headers)) {
                $headers = $headers[0] ?? null;
            }
            static::assertNotFalse(str_contains((string) $headers, 'test-key'));

            /** @var array<string, mixed> $body */
            $body = json_decode((string) ($options['body'] ?? '{}'), true, 512, \JSON_THROW_ON_ERROR);
            static::assertArrayHasKey('contents', $body);
            static::assertArrayHasKey('system_instruction', $body);

            return new MockResponse(json_encode([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [['text' => 'Hello from Gemini']],
                        ],
                        'finishReason' => 'STOP',
                    ],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 10,
                    'candidatesTokenCount' => 4,
                    'totalTokenCount' => 14,
                ],
                'modelVersion' => 'gemini-2.5-flash',
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = new GeminiClient($mock, 'test-key');
        $response = $client->chat(new ChatRequest(
            messages: [
                ChatMessage::system('Be brief.'),
                ChatMessage::user('Hi'),
            ],
            model: 'gemini-2.5-flash',
        ));

        static::assertSame('Hello from Gemini', $response->content);
        static::assertSame('gemini', $response->providerId);
        static::assertSame('gemini-2.5-flash', $response->model);
        static::assertSame(FinishReason::Stop, $response->finishReason);
        static::assertSame(10, $response->usage->promptTokens);
        static::assertSame(4, $response->usage->completionTokens);
        static::assertSame(14, $response->usage->totalTokens);
    }

    public function testNativeImageExtractsInlineData(): void
    {
        $mock = new MockHttpClient(static function (string $method, string $url): MockResponse {
            static::assertStringContainsString('models/gemini-2.5-flash-image:generateContent', $url);

            return new MockResponse(json_encode([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Here is an image'],
                                [
                                    'inlineData' => [
                                        'mimeType' => 'image/png',
                                        'data' => 'aW1hZ2UtYnl0ZXM=',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = new GeminiClient($mock, 'test-key');
        $response = $client->generateImage(new ImageRequest(
            prompt: 'A red shoe',
            model: 'gemini-2.5-flash-image',
        ));

        static::assertCount(1, $response->images);
        static::assertSame('aW1hZ2UtYnl0ZXM=', $response->images[0]->b64Json);
        static::assertSame('gemini', $response->providerId);
    }

    public function testImagenPredictPath(): void
    {
        $mock = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            static::assertStringContainsString('models/imagen-4.0-generate-001:predict', $url);
            /** @var array<string, mixed> $body */
            $body = json_decode((string) ($options['body'] ?? '{}'), true, 512, \JSON_THROW_ON_ERROR);
            static::assertArrayHasKey('instances', $body);
            static::assertArrayHasKey('parameters', $body);

            return new MockResponse(json_encode([
                'predictions' => [
                    ['bytesBase64Encoded' => 'aW1hZ2Vu'],
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = new GeminiClient($mock, 'test-key');
        $response = $client->generateImage(new ImageRequest(
            prompt: 'A cat',
            model: 'imagen-4.0-generate-001',
            size: '1024x1024',
        ));

        static::assertSame('aW1hZ2Vu', $response->first()?->b64Json);
    }

    public function testHttpErrorThrows(): void
    {
        $mock = new MockHttpClient([
            new MockResponse('{"error":{"message":"bad key"}}', ['http_code' => 401]),
        ]);

        $client = new GeminiClient($mock, 'bad');

        $this->expectException(ProviderHttpException::class);
        $client->chat(new ChatRequest(messages: [ChatMessage::user('x')]));
    }
}
