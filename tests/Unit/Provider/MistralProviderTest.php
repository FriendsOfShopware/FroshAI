<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Contract\LlmClientInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Exception\ProviderNotConfiguredException;
use Frosh\AI\Provider\Mistral\MistralProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class MistralProviderTest extends TestCase
{
    public function testIdentityAndDescriptor(): void
    {
        $provider = $this->createProvider([]);

        static::assertSame('mistral', $provider->getId());
        static::assertSame('Mistral', $provider->getName());

        $descriptor = $provider->getDescriptor();
        static::assertSame('mistral', $descriptor->id);
        static::assertSame('mistral', $descriptor->modelsDevId);
        static::assertSame(['api_key'], $descriptor->authMethods);
    }

    public function testCapabilitiesExcludeImageGeneration(): void
    {
        $provider = $this->createProvider([]);
        $capabilities = $provider->getCapabilities();

        static::assertContains(Capability::TextGeneration, $capabilities);
        static::assertContains(Capability::StructuredOutput, $capabilities);
        static::assertContains(Capability::ToolCalling, $capabilities);
        static::assertNotContains(Capability::ImageGeneration, $capabilities);
        static::assertNotContains(Capability::Embeddings, $capabilities);
    }

    public function testIsConfiguredFalseWithoutApiKey(): void
    {
        $provider = $this->createProvider([]);
        static::assertFalse($provider->isConfigured());
    }

    public function testIsConfiguredTrueWithApiKey(): void
    {
        $provider = $this->createProvider(['FroshAI.config.mistralApiKey' => 'test-key']);
        static::assertTrue($provider->isConfigured());
    }

    public function testGetClientThrowsWhenNotConfigured(): void
    {
        $provider = $this->createProvider([]);

        $this->expectException(ProviderNotConfiguredException::class);
        $provider->getClient();
    }

    public function testGetClientReturnsLlmClientWhenConfigured(): void
    {
        $provider = $this->createProvider(['FroshAI.config.mistralApiKey' => 'test-key']);

        static::assertInstanceOf(LlmClientInterface::class, $provider->getClient());
    }

    public function testAdminStatusReflectsConfiguration(): void
    {
        $unconfigured = $this->createProvider([]);
        static::assertFalse($unconfigured->getAdminStatus()['configured']);

        $configured = $this->createProvider(['FroshAI.config.mistralApiKey' => 'test-key']);
        $status = $configured->getAdminStatus();
        static::assertTrue($status['configured']);
        static::assertSame(MistralProvider::DEFAULT_BASE_URL, $status['baseUrl']);
        static::assertSame(MistralProvider::DEFAULT_MODEL, $status['defaultModel']);
    }

    /**
     * @param array<string, string> $config
     */
    private function createProvider(array $config): MistralProvider
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('getString')->willReturnCallback(
            static fn (string $key): string => $config[$key] ?? '',
        );

        return new MistralProvider(
            $this->createMock(HttpClientInterface::class),
            $systemConfig,
        );
    }
}
