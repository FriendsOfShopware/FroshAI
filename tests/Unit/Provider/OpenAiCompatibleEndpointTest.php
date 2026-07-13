<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Provider\OpenAiCompatible\OpenAiCompatibleEndpoint;
use PHPUnit\Framework\TestCase;

final class OpenAiCompatibleEndpointTest extends TestCase
{
    public function testProviderIdPrefix(): void
    {
        $endpoint = OpenAiCompatibleEndpoint::fromArray([
            'id' => 'Ollama Local!',
            'name' => 'Ollama',
            'baseUrl' => 'http://127.0.0.1:11434/v1',
            'defaultModel' => 'llama3.2',
        ]);

        static::assertSame('ollama-local', $endpoint->id);
        static::assertSame('compat.ollama-local', $endpoint->providerId());
        static::assertTrue(OpenAiCompatibleEndpoint::isCompatibleProviderId($endpoint->providerId()));
        static::assertSame('ollama-local', OpenAiCompatibleEndpoint::endpointIdFromProviderId($endpoint->providerId()));
        static::assertTrue($endpoint->isConfigured());
        static::assertArrayNotHasKey('apiKey', $endpoint->toPublicArray());
        static::assertTrue($endpoint->toPublicArray()['hasApiKey'] === false);
    }
}
