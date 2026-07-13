<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Exception\ProviderHttpException;
use Frosh\AI\Provider\OpenAi\OpenAiImageClient;
use Frosh\AI\Request\ImageRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenAiImageClientTest extends TestCase
{
    public function testGenerateImageMapsB64Response(): void
    {
        $payload = [
            'created' => 1,
            'data' => [
                [
                    'b64_json' => 'iVBORw0KGgo=',
                    'revised_prompt' => 'A refined prompt',
                ],
            ],
        ];

        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($payload): MockResponse {
            static::assertSame('POST', $method);
            static::assertStringEndsWith('/images/generations', $url);

            $body = json_decode($options['body'] ?? '{}', true, 512, \JSON_THROW_ON_ERROR);
            static::assertSame('gpt-image-1', $body['model']);
            static::assertSame('A cat', $body['prompt']);
            static::assertSame('1024x1024', $body['size']);
            // gpt-image models omit response_format
            static::assertArrayNotHasKey('response_format', $body);

            return new MockResponse((string) json_encode($payload, \JSON_THROW_ON_ERROR), [
                'http_code' => 200,
                'response_headers' => ['content-type' => 'application/json'],
            ]);
        });

        $client = new OpenAiImageClient($http, 'sk-test', defaultModel: 'gpt-image-1');
        $response = $client->generateImage(new ImageRequest(
            prompt: 'A cat',
            model: 'gpt-image-1',
        ));

        static::assertCount(1, $response->images);
        static::assertSame('iVBORw0KGgo=', $response->first()?->b64Json);
        static::assertSame('A refined prompt', $response->first()?->revisedPrompt);
        static::assertStringStartsWith('data:image/png;base64,', (string) $response->first()?->dataUri());
    }

    public function testDallE3SendsResponseFormatAndForcesN1(): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = json_decode($options['body'] ?? '{}', true, 512, \JSON_THROW_ON_ERROR);
            static::assertSame('dall-e-3', $body['model']);
            static::assertSame(1, $body['n']);
            static::assertSame('b64_json', $body['response_format']);

            return new MockResponse((string) json_encode([
                'data' => [['b64_json' => 'abc', 'url' => null]],
            ], \JSON_THROW_ON_ERROR), [
                'http_code' => 200,
                'response_headers' => ['content-type' => 'application/json'],
            ]);
        });

        $client = new OpenAiImageClient($http, 'sk-test');
        $response = $client->generateImage(new ImageRequest(
            prompt: 'logo',
            model: 'dall-e-3',
            count: 4,
        ));

        static::assertSame('abc', $response->first()?->b64Json);
    }

    public function testHttpErrorThrows(): void
    {
        $http = new MockHttpClient([
            new MockResponse('{"error":{"message":"billing hard limit"}}', ['http_code' => 400]),
        ]);

        $client = new OpenAiImageClient($http, 'sk-test');

        $this->expectException(ProviderHttpException::class);

        $client->generateImage(new ImageRequest(prompt: 'x', model: 'dall-e-3'));
    }
}
