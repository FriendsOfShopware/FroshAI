<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Auth\ChatGptAuthService;
use Frosh\AI\Auth\ChatGptCredentials;
use Frosh\AI\Auth\ChatGptTokenStore;
use Frosh\AI\Auth\DeviceAuthClient;
use Frosh\AI\Auth\SecretEncryptor;
use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Provider\OpenAi\ChatGptCodexClient;
use Frosh\AI\Request\ChatRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChatGptCodexClientTest extends TestCase
{
    public function testChatUsesCodexStreamShapeAndParsesSse(): void
    {
        $auth = $this->createAuth();

        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            static::assertSame('POST', $method);
            static::assertStringEndsWith('/responses', $url);

            $headers = $options['headers'] ?? [];
            $flat = \is_array($headers) ? implode("\n", array_map(
                static fn ($v, $k) => \is_int($k) ? (string) $v : $k . ': ' . $v,
                $headers,
                array_keys($headers),
            )) : (string) $headers;
            static::assertStringContainsString('Bearer tok', $flat);
            static::assertStringContainsString('acc-1', $flat);
            static::assertStringContainsString('text/event-stream', $flat);

            $body = json_decode($options['body'] ?? '{}', true, 512, \JSON_THROW_ON_ERROR);
            static::assertSame('gpt-5.4', $body['model']);
            static::assertTrue($body['stream']);
            static::assertSame('auto', $body['tool_choice']);
            static::assertArrayNotHasKey('temperature', $body);
            static::assertArrayNotHasKey('max_output_tokens', $body);
            static::assertSame('Be brief', $body['instructions']);
            static::assertSame('user', $body['input'][0]['role']);

            $sse = <<<'SSE'
event: response.output_text.delta
data: {"type":"response.output_text.delta","delta":"Hello "}

event: response.output_text.delta
data: {"type":"response.output_text.delta","delta":"from Codex"}

event: response.completed
data: {"type":"response.completed","response":{"model":"gpt-5.4","status":"completed","output":[{"type":"message","role":"assistant","content":[{"type":"output_text","text":"Hello from Codex"}]}],"usage":{"input_tokens":10,"output_tokens":4,"total_tokens":14}}}

SSE;

            return new MockResponse($sse, [
                'http_code' => 200,
                'response_headers' => ['content-type' => 'text/event-stream'],
            ]);
        });

        $client = new ChatGptCodexClient($http, $auth);
        $response = $client->chat(new ChatRequest(
            messages: [
                ChatMessage::system('Be brief'),
                ChatMessage::user('Hi'),
            ],
            model: 'gpt-5.4',
            temperature: 0.7,
            maxTokens: 512,
        ));

        static::assertSame('Hello from Codex', $response->content);
        static::assertSame('gpt-5.4', $response->model);
        static::assertSame(10, $response->usage->promptTokens);
        static::assertSame(4, $response->usage->completionTokens);
    }

    public function testHttpErrorIncludesProviderBody(): void
    {
        $auth = $this->createAuth();
        $http = new MockHttpClient(new MockResponse(
            (string) json_encode([
                'error' => [
                    'message' => 'Unsupported parameter: temperature',
                    'type' => 'invalid_request_error',
                    'code' => 'unsupported_parameter',
                ],
            ], \JSON_THROW_ON_ERROR),
            ['http_code' => 400],
        ));

        $client = new ChatGptCodexClient($http, $auth);

        try {
            $client->chat(new ChatRequest(messages: [ChatMessage::user('x')], model: 'gpt-5.4'));
            static::fail('Expected ProviderHttpException');
        } catch (ProviderHttpException $e) {
            static::assertSame(400, $e->statusCode);
            static::assertStringContainsString('Unsupported parameter: temperature', $e->getMessage());
            static::assertStringContainsString('unsupported_parameter', $e->getMessage());
        }
    }

    private function createAuth(): ChatGptAuthService
    {
        $credentials = new ChatGptCredentials(
            accessToken: 'tok',
            refreshToken: 'ref',
            idToken: 'id',
            accountId: 'acc-1',
            email: 'a@b.c',
            planType: 'plus',
            accessTokenExpiresAt: time() + 3600,
        );

        $config = $this->createMock(SystemConfigService::class);
        $config->method('getString')->willReturn(
            (new SecretEncryptor('test-secret'))->encrypt(
                (string) json_encode($credentials->toArray(), \JSON_THROW_ON_ERROR),
            ),
        );

        return new ChatGptAuthService(
            new DeviceAuthClient(new MockHttpClient()),
            new ChatGptTokenStore($config, new SecretEncryptor('test-secret')),
            new NullLogger(),
        );
    }
}
