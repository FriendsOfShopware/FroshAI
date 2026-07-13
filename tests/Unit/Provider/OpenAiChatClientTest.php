<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Enum\FinishReason;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Provider\OpenAi\OpenAiChatClient;
use Frosh\AI\Request\ChatRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenAiChatClientTest extends TestCase
{
    public function testChatMapsSuccessfulResponse(): void
    {
        $payload = [
            'id' => 'chatcmpl-1',
            'model' => 'gpt-4o-2024-08-06',
            'choices' => [
                [
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => 'Hello world'],
                    'finish_reason' => 'stop',
                ],
            ],
            'usage' => [
                'prompt_tokens' => 12,
                'completion_tokens' => 3,
                'total_tokens' => 15,
            ],
        ];

        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($payload): MockResponse {
            static::assertSame('POST', $method);
            static::assertStringEndsWith('/chat/completions', $url);
            static::assertStringContainsString('Bearer test-key', $options['headers']['Authorization'] ?? implode("\n", $options['headers'] ?? []));

            $body = json_decode($options['body'] ?? '{}', true, 512, \JSON_THROW_ON_ERROR);
            static::assertSame('gpt-4o', $body['model']);
            static::assertSame('system', $body['messages'][0]['role']);
            static::assertSame('user', $body['messages'][1]['role']);

            return new MockResponse((string) json_encode($payload, \JSON_THROW_ON_ERROR), [
                'http_code' => 200,
                'response_headers' => ['content-type' => 'application/json'],
            ]);
        });

        $client = new OpenAiChatClient($http, 'test-key', defaultModel: 'gpt-4o');

        $response = $client->chat(new ChatRequest(
            messages: [
                ChatMessage::system('Be brief'),
                ChatMessage::user('Hi'),
            ],
            temperature: 0.2,
            maxTokens: 50,
        ));

        static::assertSame('Hello world', $response->content);
        static::assertSame('openai', $response->providerId);
        static::assertSame('gpt-4o-2024-08-06', $response->model);
        static::assertSame(FinishReason::Stop, $response->finishReason);
        static::assertSame(12, $response->usage->promptTokens);
        static::assertSame(3, $response->usage->completionTokens);
        static::assertSame(15, $response->usage->totalTokens);
    }

    public function testChatThrowsOnHttpError(): void
    {
        $http = new MockHttpClient(new MockResponse('{"error":{"message":"nope"}}', [
            'http_code' => 401,
            'response_headers' => ['content-type' => 'application/json'],
        ]));

        $client = new OpenAiChatClient($http, 'bad-key');

        $this->expectException(ProviderHttpException::class);

        $client->chat(new ChatRequest(messages: [ChatMessage::user('x')]));
    }

    public function testJsonSchemaResponseFormat(): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = json_decode($options['body'] ?? '{}', true, 512, \JSON_THROW_ON_ERROR);
            static::assertSame('json_schema', $body['response_format']['type']);
            static::assertSame('title', $body['response_format']['json_schema']['name']);

            return new MockResponse((string) json_encode([
                'model' => 'gpt-4o',
                'choices' => [
                    ['message' => ['content' => '{"title":"T"}'], 'finish_reason' => 'stop'],
                ],
            ], \JSON_THROW_ON_ERROR), [
                'http_code' => 200,
                'response_headers' => ['content-type' => 'application/json'],
            ]);
        });

        $client = new OpenAiChatClient($http, 'test-key');
        $response = $client->chat(new ChatRequest(
            messages: [ChatMessage::user('t')],
            responseSchema: [
                'name' => 'title',
                'schema' => [
                    'type' => 'object',
                    'properties' => ['title' => ['type' => 'string']],
                    'required' => ['title'],
                ],
            ],
        ));

        static::assertSame('{"title":"T"}', $response->content);
    }

    public function testExtractsContentFromMultipartAndReasoningFallback(): void
    {
        $payload = [
            'model' => 'qwen/qwen3.6-35b-a3b',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => '',
                        'reasoning_content' => "Thinking steps...\n\n<p>Red sneakers for everyday wear.</p>",
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
        ];

        $http = new MockHttpClient(new MockResponse((string) json_encode($payload, \JSON_THROW_ON_ERROR), [
            'http_code' => 200,
            'response_headers' => ['content-type' => 'application/json'],
        ]));

        $client = new OpenAiChatClient($http, 'test-key');
        $response = $client->chat(new ChatRequest(messages: [ChatMessage::user('desc')]));

        static::assertStringContainsString('<p>Red sneakers for everyday wear.</p>', $response->content);
    }

    public function testExtractsMultipartContentArray(): void
    {
        $payload = [
            'model' => 'local',
            'choices' => [
                [
                    'message' => [
                        'role' => 'assistant',
                        'content' => [
                            ['type' => 'text', 'text' => '<p>Hello</p>'],
                        ],
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
        ];

        $http = new MockHttpClient(new MockResponse((string) json_encode($payload, \JSON_THROW_ON_ERROR), [
            'http_code' => 200,
            'response_headers' => ['content-type' => 'application/json'],
        ]));

        $client = new OpenAiChatClient($http, 'test-key');
        $response = $client->chat(new ChatRequest(messages: [ChatMessage::user('hi')]));

        static::assertSame('<p>Hello</p>', $response->content);
    }

    public function testDisablesThinkingFlagsInRequestBody(): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = json_decode($options['body'] ?? '{}', true, 512, \JSON_THROW_ON_ERROR);
            static::assertFalse($body['enable_thinking']);
            static::assertFalse($body['chat_template_kwargs']['enable_thinking']);

            return new MockResponse((string) json_encode([
                'choices' => [['message' => ['content' => 'ok'], 'finish_reason' => 'stop']],
            ], \JSON_THROW_ON_ERROR), [
                'http_code' => 200,
                'response_headers' => ['content-type' => 'application/json'],
            ]);
        });

        $client = new OpenAiChatClient($http, 'test-key');
        $client->chat(new ChatRequest(messages: [ChatMessage::user('x')]));
    }
}
