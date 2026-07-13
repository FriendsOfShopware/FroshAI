<?php declare(strict_types=1);

namespace Frosh\AI\Auth;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Persists ChatGPT OAuth tokens (encrypted) in system config.
 */
final class ChatGptTokenStore
{
    public const CONFIG_KEY = 'FroshAI.config.chatGptTokensEncrypted';

    public function __construct(
        private readonly SystemConfigService $systemConfigService,
        private readonly SecretEncryptor $encryptor,
    ) {
    }

    public function load(): ?ChatGptCredentials
    {
        $encoded = $this->systemConfigService->getString(self::CONFIG_KEY);
        if ($encoded === '') {
            return null;
        }

        try {
            $json = $this->encryptor->decrypt($encoded);
            /** @var array<string, mixed> $data */
            $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        $credentials = ChatGptCredentials::fromArray($data);
        if ($credentials->accessToken === '' || $credentials->refreshToken === '') {
            return null;
        }

        return $credentials;
    }

    public function save(ChatGptCredentials $credentials): void
    {
        $json = json_encode($credentials->toArray(), \JSON_THROW_ON_ERROR);
        $this->systemConfigService->set(self::CONFIG_KEY, $this->encryptor->encrypt($json));
    }

    public function clear(): void
    {
        $this->systemConfigService->delete(self::CONFIG_KEY);
    }

    public function isConnected(): bool
    {
        return $this->load() !== null;
    }
}
