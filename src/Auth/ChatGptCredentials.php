<?php declare(strict_types=1);

namespace Frosh\AI\Auth;

/**
 * OAuth tokens obtained via ChatGPT device-code (Codex) login.
 */
final readonly class ChatGptCredentials
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public string $idToken,
        public ?string $accountId = null,
        public ?string $email = null,
        public ?string $planType = null,
        public ?int $accessTokenExpiresAt = null,
        public bool $isFedramp = false,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'accessToken' => $this->accessToken,
            'refreshToken' => $this->refreshToken,
            'idToken' => $this->idToken,
            'accountId' => $this->accountId,
            'email' => $this->email,
            'planType' => $this->planType,
            'accessTokenExpiresAt' => $this->accessTokenExpiresAt,
            'isFedramp' => $this->isFedramp,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            accessToken: (string) ($data['accessToken'] ?? ''),
            refreshToken: (string) ($data['refreshToken'] ?? ''),
            idToken: (string) ($data['idToken'] ?? ''),
            accountId: isset($data['accountId']) && $data['accountId'] !== '' ? (string) $data['accountId'] : null,
            email: isset($data['email']) && $data['email'] !== '' ? (string) $data['email'] : null,
            planType: isset($data['planType']) && $data['planType'] !== '' ? (string) $data['planType'] : null,
            accessTokenExpiresAt: isset($data['accessTokenExpiresAt']) ? (int) $data['accessTokenExpiresAt'] : null,
            isFedramp: (bool) ($data['isFedramp'] ?? false),
        );
    }

    public function isExpired(int $skewSeconds = 120): bool
    {
        if ($this->accessTokenExpiresAt === null) {
            return false;
        }

        return time() >= ($this->accessTokenExpiresAt - $skewSeconds);
    }

    /**
     * Non-secret summary for admin UI / status API.
     *
     * @return array<string, mixed>
     */
    public function publicSummary(): array
    {
        return [
            'connected' => true,
            'email' => $this->email,
            'planType' => $this->planType,
            'accountId' => $this->accountId,
            'accessTokenExpiresAt' => $this->accessTokenExpiresAt,
        ];
    }
}
