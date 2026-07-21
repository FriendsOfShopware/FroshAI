<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Enum\FinishReason;
use Frosh\AI\Exception\ImageGenerationNotSupportedException;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Provider\Anthropic\AnthropicClient;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AnthropicClientTest extends TestCase
{
    public function testChatMapsMessagesResponse(): void
    {
        $mock = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            static::assertSame('POST', $method);
            static::assertStringContainsString('/v1/messages', $url);

            $apiKey = $options['normalized_headers']['x-api-key']
                ?? $options['headers']['x-api-key']
                ?? null;
            if (\is_array($apiKey)) {
                $apiKey = $apiKey[0] ?? null;
            }
            static::assertNotFalse(str_contains((string) $apiKey, 'test-key'));

            $version = $options['normalized_headers']['anthropic-version']
                ?? $options['headers']['anthropic-version']
                ?? null;
            if (\is_array($version)) {
                $version = $version[0] ?? null;
            }
            static::assertNotFalse(str_contains((string) $version, AnthropicClient::API_VERSION));

            /** @var array<string, mixed> $body */
            $body = json_decode((string) ($options['body'] ?? '{}'), true, 512, \JSON_THROW_ON_ERROR);
            static::assertSame('claude-sonnet-4-5', $body['model']);
            static::assertSame('Be brief.', $body['system']);
            static::assertSame(4096, $body['max_tokens']);
            static::assertSame([
                ['role' => 'user', 'content' => 'Hi'],
            ], $body['messages']);

            return new MockResponse(json_encode([
                'id' => 'msg_123',
                'model' => 'claude-sonnet-4-5',
                'content' => [
                    ['type' => 'text', 'text' => 'Hello from Claude'],
                ],
                'stop_reason' => 'end_turn',
                'usage' => [
                    'input_tokens' => 12,
                    'output_tokens' => 5,
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = new AnthropicClient($mock, 'test-key');
        $response = $client->chat(new ChatRequest(
            messages: [
                ChatMessage::system('Be brief.'),
                ChatMessage::user('Hi'),
            ],
            model: 'claude-sonnet-4-5',
        ));

        static::assertSame('Hello from Claude', $response->content);
        static::assertSame('anthropic', $response->providerId);
        static::assertSame('claude-sonnet-4-5', $response->model);
        static::assertSame(FinishReason::Stop, $response->finishReason);
        static::assertSame(12, $response->usage->promptTokens);
        static::assertSame(5, $response->usage->completionTokens);
        static::assertSame(17, $response->usage->totalTokens);
    }

    public function testStructuredOutputUsesForcedTool(): void
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string'],
            ],
            'required' => ['title'],
        ];

        $mock = new MockHttpClient(static function (string $method, string $url, array $options) use ($schema): MockResponse {
            /** @var array<string, mixed> $body */
            $body = json_decode((string) ($options['body'] ?? '{}'), true, 512, \JSON_THROW_ON_ERROR);
            static::assertSame($schema, $body['tools'][0]['input_schema']);
            static::assertSame('structured_output', $body['tools'][0]['name']);
            static::assertSame(
                ['type' => 'tool', 'name' => 'structured_output'],
                $body['tool_choice'],
            );

            return new MockResponse(json_encode([
                'id' => 'msg_456',
                'model' => 'claude-sonnet-4-5',
                'content' => [
                    [
                        'type' => 'tool_use',
                        'id' => 'toolu_1',
                        'name' => 'structured_output',
                        'input' => ['title' => 'Red shoe'],
                    ],
                ],
                'stop_reason' => 'tool_use',
                'usage' => [
                    'input_tokens' => 20,
                    'output_tokens' => 8,
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = new AnthropicClient($mock, 'test-key');
        $response = $client->chat(new ChatRequest(
            messages: [ChatMessage::user('Give me a product title')],
            responseSchema: ['schema' => $schema],
        ));

        static::assertSame(FinishReason::ToolCalls, $response->finishReason);
        $decoded = json_decode($response->content, true, 512, \JSON_THROW_ON_ERROR);
        static::assertSame(['title' => 'Red shoe'], $decoded);
    }

    public function testMaxTokensFinishReasonMapping(): void
    {
        $mock = new MockHttpClient([
            new MockResponse(json_encode([
                'model' => 'claude-sonnet-4-5',
                'content' => [['type' => 'text', 'text' => 'truncated…']],
                'stop_reason' => 'max_tokens',
                'usage' => ['input_tokens' => 3, 'output_tokens' => 4096],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]),
        ]);

        $client = new AnthropicClient($mock, 'test-key');
        $response = $client->chat(new ChatRequest(messages: [ChatMessage::user('x')]));

        static::assertSame(FinishReason::Length, $response->finishReason);
    }

    public function testHttpErrorThrows(): void
    {
        $mock = new MockHttpClient([
            new MockResponse('{"error":{"message":"invalid x-api-key"}}', ['http_code' => 401]),
        ]);

        $client = new AnthropicClient($mock, 'bad');

        $this->expectException(ProviderHttpException::class);
        $client->chat(new ChatRequest(messages: [ChatMessage::user('x')]));
    }

    public function testImageGenerationThrowsNotSupported(): void
    {
        $mock = new MockHttpClient();
        $client = new AnthropicClient($mock, 'test-key');

        $this->expectException(ImageGenerationNotSupportedException::class);
        $client->generateImage(new ImageRequest(prompt: 'A red shoe'));
    }
}
