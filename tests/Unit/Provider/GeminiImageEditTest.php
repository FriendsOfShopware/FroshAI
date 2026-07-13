<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Provider\Gemini\GeminiClient;
use Frosh\AI\Request\ImageInput;
use Frosh\AI\Request\ImageRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GeminiImageEditTest extends TestCase
{
    public function testEditSendsInlineSourceAndPrompt(): void
    {
        $mock = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            static::assertSame('POST', $method);
            static::assertStringContainsString('generateContent', $url);

            /** @var array<string, mixed> $body */
            $body = json_decode((string) ($options['body'] ?? '{}'), true, 512, \JSON_THROW_ON_ERROR);
            $parts = $body['contents'][0]['parts'] ?? [];
            static::assertIsArray($parts);
            static::assertCount(2, $parts);
            static::assertArrayHasKey('inlineData', $parts[0]);
            static::assertSame('aW1n', $parts[0]['inlineData']['data'] ?? null);
            static::assertSame('Remove background', $parts[1]['text'] ?? null);
            static::assertSame(['TEXT', 'IMAGE'], $body['generationConfig']['responseModalities'] ?? null);

            return new MockResponse(json_encode([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['inlineData' => ['mimeType' => 'image/png', 'data' => 'cmVzdWx0']],
                            ],
                        ],
                    ],
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = new GeminiClient($mock, 'key');
        $response = $client->generateImage(new ImageRequest(
            prompt: 'Remove background',
            model: 'gemini-2.5-flash-image',
            sourceImages: [ImageInput::fromBase64('aW1n', 'image/png')],
        ));

        static::assertTrue($response->images[0]->hasBase64());
        static::assertSame('cmVzdWx0', $response->images[0]->b64Json);
    }
}
