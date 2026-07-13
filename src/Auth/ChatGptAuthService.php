<?php declare(strict_types=1);

namespace Frosh\AI\Auth;

use Frosh\AI\Exception\ProviderNotConfiguredException;
use Psr\Log\LoggerInterface;

/**
 * High-level ChatGPT device-auth lifecycle for the OpenAI provider.
 */
final class ChatGptAuthService
{
    public function __construct(
        private readonly DeviceAuthClient $deviceAuth,
        private readonly ChatGptTokenStore $tokenStore,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{
     *     verificationUrl: string,
     *     userCode: string,
     *     deviceAuthId: string,
     *     interval: int,
     *     expiresIn: int
     * }
     */
    public function startDeviceLogin(): array
    {
        return $this->deviceAuth->start();
    }

    /**
     * Poll once. When complete, persists tokens and returns public summary.
     *
     * @return array{status: 'pending'|'complete', credentials?: array<string, mixed>}
     */
    public function pollDeviceLogin(string $deviceAuthId, string $userCode): array
    {
        $credentials = $this->deviceAuth->complete($deviceAuthId, $userCode);
        if ($credentials === null) {
            return ['status' => 'pending'];
        }

        $this->tokenStore->save($credentials);

        return [
            'status' => 'complete',
            'credentials' => $credentials->publicSummary(),
        ];
    }

    public function disconnect(): void
    {
        $this->tokenStore->clear();
    }

    public function isConnected(): bool
    {
        return $this->tokenStore->isConnected();
    }

    public function getPublicStatus(): ?array
    {
        $credentials = $this->tokenStore->load();

        return $credentials?->publicSummary();
    }

    /**
     * Returns valid credentials, refreshing the access token when needed.
     */
    public function getValidCredentials(bool $forceRefresh = false): ChatGptCredentials
    {
        $credentials = $this->tokenStore->load();
        if ($credentials === null) {
            throw new ProviderNotConfiguredException('openai');
        }

        if (!$forceRefresh && !$credentials->isExpired()) {
            return $credentials;
        }

        return $this->refreshAndStore($credentials);
    }

    private function refreshAndStore(ChatGptCredentials $credentials): ChatGptCredentials
    {
        try {
            $refreshed = $this->deviceAuth->refresh($credentials->refreshToken);
            // Keep refresh token rotation if server omits a new one.
            if ($refreshed->refreshToken === '') {
                $refreshed = new ChatGptCredentials(
                    accessToken: $refreshed->accessToken,
                    refreshToken: $credentials->refreshToken,
                    idToken: $refreshed->idToken !== '' ? $refreshed->idToken : $credentials->idToken,
                    accountId: $refreshed->accountId ?? $credentials->accountId,
                    email: $refreshed->email ?? $credentials->email,
                    planType: $refreshed->planType ?? $credentials->planType,
                    accessTokenExpiresAt: $refreshed->accessTokenExpiresAt,
                    isFedramp: $refreshed->isFedramp,
                );
            }
            $this->tokenStore->save($refreshed);

            return $refreshed;
        } catch (\Throwable $e) {
            $this->logger->warning('FroshAI: ChatGPT token refresh failed: {message}', [
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            // Last resort: try the existing token (might still work).
            if ($credentials->accessToken !== '') {
                return $credentials;
            }

            throw $e;
        }
    }
}
