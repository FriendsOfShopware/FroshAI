<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Provider;

use Frosh\AI\Auth\ChatGptAuthService;
use Frosh\AI\Auth\ChatGptCredentials;
use Frosh\AI\Auth\ChatGptTokenStore;
use Frosh\AI\Auth\DeviceAuthClient;
use Frosh\AI\Auth\SecretEncryptor;
use Frosh\AI\Provider\OpenAi\OpenAiLiveModelClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenAiLiveModelClientTest extends TestCase
{
    public function testMapChatGptModelsFiltersHiddenAndSorts(): void
    {
        $client = $this->createClient(new MockHttpClient());

        $mapped = $client->mapChatGptModels([
            'models' => [
                [
                    'slug' => 'gpt-old',
                    'display_name' => 'Old',
                    'visibility' => 'hide',
                    'priority' => 100,
                ],
                [
                    'slug' => 'gpt-5.4',
                    'display_name' => 'GPT-5.4',
                    'description' => 'Default',
                    'visibility' => 'list',
                    'priority' => 10,
                    'context_window' => 128000,
                    'supported_in_api' => true,
                ],
                [
                    'slug' => 'gpt-5.4-mini',
                    'display_name' => 'GPT-5.4 mini',
                    'visibility' => 'list',
                    'priority' => 20,
                ],
            ],
        ]);

        static::assertCount(2, $mapped);
        static::assertSame('gpt-5.4-mini', $mapped[0]['id']);
        static::assertSame('gpt-5.4', $mapped[1]['id']);
        static::assertSame(128000, $mapped[1]['contextLimit']);
        static::assertSame('chatgpt', $mapped[1]['source']);
    }

    public function testListChatGptModelsHitsCodexEndpoint(): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            static::assertSame('GET', $method);
            static::assertStringContainsString('chatgpt.com/backend-api/codex/models', $url);
            static::assertStringContainsString('client_version=' . rawurlencode(OpenAiLiveModelClient::CLIENT_VERSION), $url);

            return new MockResponse((string) json_encode([
                'models' => [
                    [
                        'slug' => 'gpt-5.4',
                        'display_name' => 'GPT-5.4',
                        'visibility' => 'list',
                        'priority' => 1,
                        'supported_reasoning_levels' => [],
                        'shell_type' => 'default',
                        'supported_in_api' => true,
                        'base_instructions' => '',
                        'support_verbosity' => false,
                        'truncation_policy' => ['mode' => 'tokens', 'limit' => 1],
                        'supports_parallel_tool_calls' => false,
                        'experimental_supported_tools' => [],
                    ],
                ],
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = $this->createClient($http, withChatGpt: true);
        $models = $client->listChatGptModels();

        static::assertCount(1, $models);
        static::assertSame('gpt-5.4', $models[0]['id']);
    }

    public function testMapApiKeyModelsSkipsEmbeddings(): void
    {
        $client = $this->createClient(new MockHttpClient());
        $mapped = $client->mapApiKeyModels([
            'data' => [
                ['id' => 'gpt-4o'],
                ['id' => 'text-embedding-3-small'],
                ['id' => 'whisper-1'],
            ],
        ]);

        static::assertCount(1, $mapped);
        static::assertSame('gpt-4o', $mapped[0]['id']);
        static::assertSame('api_key', $mapped[0]['source']);
    }

    private function createClient(MockHttpClient $http, bool $withChatGpt = false): OpenAiLiveModelClient
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getString')->willReturnCallback(static function (string $key) use ($withChatGpt): string {
            if ($key === 'FroshAI.config.openAiApiKey') {
                return 'sk-test';
            }
            if ($key === ChatGptTokenStore::CONFIG_KEY && $withChatGpt) {
                $creds = new ChatGptCredentials(
                    accessToken: 'tok',
                    refreshToken: 'ref',
                    idToken: 'id',
                    accountId: 'acc',
                    accessTokenExpiresAt: time() + 3600,
                );

                return (new SecretEncryptor('test-secret'))->encrypt(
                    (string) json_encode($creds->toArray(), \JSON_THROW_ON_ERROR),
                );
            }

            return '';
        });

        $auth = new ChatGptAuthService(
            new DeviceAuthClient(new MockHttpClient()),
            new ChatGptTokenStore($config, new SecretEncryptor('test-secret')),
            new NullLogger(),
        );

        return new OpenAiLiveModelClient($http, $auth, $config, new NullLogger());
    }

    public function testExtractModelListHandlesKeyedMap(): void
    {
        $client = $this->createClient(new MockHttpClient());
        $list = $client->extractModelList([
            'gpt-5.4' => ['display_name' => 'GPT-5.4', 'visibility' => 'list'],
        ]);

        static::assertCount(1, $list);
        static::assertSame('gpt-5.4', $list[0]['slug']);
    }

    public function testClientVersionIsHighEnoughForCodexCatalog(): void
    {
        // Codex models advertise minimal_client_version up to ~0.144.x;
        // 0.1.0 yields an empty list from the server.
        static::assertGreaterThanOrEqual(
            version_compare(OpenAiLiveModelClient::CLIENT_VERSION, '0.144.0', '>=') ? 1 : 0,
            1,
        );
        static::assertTrue(version_compare(OpenAiLiveModelClient::CLIENT_VERSION, '0.144.0', '>='));
    }
}
