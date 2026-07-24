<?php declare(strict_types=1);

namespace Frosh\AI\Auth;

use Frosh\AI\Exception\AiException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * OpenAI Codex device-code flow for ChatGPT subscription sign-in.
 *
 * Flow (aligned with openai/codex):
 *  1. POST /api/accounts/deviceauth/usercode  → user_code + device_auth_id
 *  2. User visits https://auth.openai.com/codex/device and enters the code
 *  3. Poll POST /api/accounts/deviceauth/token until authorization_code (+ PKCE) is issued
 *  4. POST /oauth/token (authorization_code) → access/refresh/id tokens
 *  5. Refresh via POST /oauth/token (refresh_token)
 *
 * @see https://developers.openai.com/codex/auth
 */
final class DeviceAuthClient
{
    /**
     * Public Codex CLI OAuth client id (same as openai/codex).
     */
    public const CLIENT_ID = 'app_EMoamEEZ73f0CkXaXp7hrann';

    public const DEFAULT_ISSUER = 'https://auth.openai.com';

    public const VERIFICATION_PATH = '/codex/device';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $issuer = self::DEFAULT_ISSUER,
        private readonly string $clientId = self::CLIENT_ID,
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
    public function start(): array
    {
        $url = $this->accountsBase() . '/deviceauth/usercode';
        $response = $this->httpClient->request('POST', $url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'json' => ['client_id' => $this->clientId],
            'timeout' => 30,
        ]);

        $status = $response->getStatusCode();
        $body = $response->getContent(false);
        if ($status < 200 || $status >= 300) {
            throw new AiException(\sprintf('Device auth usercode failed (HTTP %d): %s', $status, $this->truncate($body)));
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);

        $userCode = (string) ($payload['user_code'] ?? $payload['usercode'] ?? '');
        $deviceAuthId = (string) ($payload['device_auth_id'] ?? '');
        $interval = (int) ($payload['interval'] ?? 5);
        if ($interval < 1) {
            $interval = 5;
        }

        if ($userCode === '' || $deviceAuthId === '') {
            throw new AiException('Device auth response missing user_code or device_auth_id.');
        }

        return [
            'verificationUrl' => rtrim($this->issuer, '/') . self::VERIFICATION_PATH,
            'userCode' => $userCode,
            'deviceAuthId' => $deviceAuthId,
            'interval' => $interval,
            'expiresIn' => 15 * 60,
        ];
    }

    /**
     * One poll attempt. Returns null while the user has not finished authorization.
     *
     * @return array{authorizationCode: string, codeVerifier: string, codeChallenge: string}|null
     */
    public function pollOnce(string $deviceAuthId, string $userCode): ?array
    {
        $url = $this->accountsBase() . '/deviceauth/token';
        $response = $this->httpClient->request('POST', $url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'json' => [
                'device_auth_id' => $deviceAuthId,
                'user_code' => $userCode,
            ],
            'timeout' => 30,
        ]);

        $status = $response->getStatusCode();
        $body = $response->getContent(false);

        // Pending / not ready yet
        if ($status === 403 || $status === 404 || $status === 428) {
            return null;
        }

        if ($status < 200 || $status >= 300) {
            throw new AiException(\sprintf('Device auth poll failed (HTTP %d): %s', $status, $this->truncate($body)));
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);

        $code = (string) ($payload['authorization_code'] ?? '');
        $verifier = (string) ($payload['code_verifier'] ?? '');
        $challenge = (string) ($payload['code_challenge'] ?? '');

        if ($code === '' || $verifier === '') {
            throw new AiException('Device auth poll response missing authorization_code or code_verifier.');
        }

        return [
            'authorizationCode' => $code,
            'codeVerifier' => $verifier,
            'codeChallenge' => $challenge,
        ];
    }

    public function exchangeAuthorizationCode(string $authorizationCode, string $codeVerifier): ChatGptCredentials
    {
        $redirectUri = rtrim($this->issuer, '/') . '/deviceauth/callback';
        $tokenUrl = rtrim($this->issuer, '/') . '/oauth/token';

        $response = $this->httpClient->request('POST', $tokenUrl, [
            'headers' => [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept' => 'application/json',
            ],
            'body' => http_build_query([
                'grant_type' => 'authorization_code',
                'code' => $authorizationCode,
                'redirect_uri' => $redirectUri,
                'client_id' => $this->clientId,
                'code_verifier' => $codeVerifier,
            ]),
            'timeout' => 30,
        ]);

        return $this->mapTokenResponse($response->getStatusCode(), $response->getContent(false));
    }

    public function refresh(string $refreshToken): ChatGptCredentials
    {
        $tokenUrl = rtrim($this->issuer, '/') . '/oauth/token';

        $response = $this->httpClient->request('POST', $tokenUrl, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'json' => [
                'client_id' => $this->clientId,
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
            ],
            'timeout' => 30,
        ]);

        return $this->mapTokenResponse($response->getStatusCode(), $response->getContent(false), $refreshToken);
    }

    /**
     * Complete a successful poll: exchange code → credentials.
     */
    public function complete(string $deviceAuthId, string $userCode): ?ChatGptCredentials
    {
        $polled = $this->pollOnce($deviceAuthId, $userCode);
        if ($polled === null) {
            return null;
        }

        return $this->exchangeAuthorizationCode(
            $polled['authorizationCode'],
            $polled['codeVerifier'],
        );
    }

    private function mapTokenResponse(int $status, string $body, ?string $fallbackRefresh = null): ChatGptCredentials
    {
        if ($status < 200 || $status >= 300) {
            throw new AiException(\sprintf('OAuth token request failed (HTTP %d): %s', $status, $this->truncate($body)));
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);

        $access = (string) ($payload['access_token'] ?? '');
        $refresh = (string) ($payload['refresh_token'] ?? $fallbackRefresh ?? '');
        $idToken = (string) ($payload['id_token'] ?? '');

        if ($access === '') {
            throw new AiException('OAuth token response missing access_token.');
        }

        $profile = JwtClaims::chatgptProfile($idToken !== '' ? $idToken : $access, $access);
        $exp = $profile['exp'];
        if ($exp === null && isset($payload['expires_in'])) {
            $exp = time() + (int) $payload['expires_in'];
        }

        return new ChatGptCredentials(
            accessToken: $access,
            refreshToken: $refresh,
            idToken: $idToken,
            accountId: $profile['accountId'],
            email: $profile['email'],
            planType: $profile['planType'],
            accessTokenExpiresAt: $exp,
            isFedramp: $profile['isFedramp'],
        );
    }

    private function accountsBase(): string
    {
        return rtrim($this->issuer, '/') . '/api/accounts';
    }

    private function truncate(string $value, int $max = 300): string
    {
        $value = trim($value);

        return \strlen($value) > $max ? substr($value, 0, $max) . '…' : $value;
    }
}
