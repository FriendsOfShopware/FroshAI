<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Auth;

use Frosh\AI\Auth\DeviceAuthClient;
use Frosh\AI\Exception\AiException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DeviceAuthClientTest extends TestCase
{
    public function testStartReturnsUserCode(): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            static::assertSame('POST', $method);
            static::assertStringContainsString('/deviceauth/usercode', $url);
            $body = json_decode($options['body'] ?? '{}', true, 512, \JSON_THROW_ON_ERROR);
            static::assertSame(DeviceAuthClient::CLIENT_ID, $body['client_id']);

            return new MockResponse((string) json_encode([
                'device_auth_id' => 'dev-1',
                'user_code' => 'ABCD-1234',
                'interval' => '5',
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = new DeviceAuthClient($http);
        $session = $client->start();

        static::assertSame('ABCD-1234', $session['userCode']);
        static::assertSame('dev-1', $session['deviceAuthId']);
        static::assertSame(5, $session['interval']);
        static::assertStringContainsString('/codex/device', $session['verificationUrl']);
    }

    public function testPollOncePendingReturnsNull(): void
    {
        $http = new MockHttpClient(new MockResponse('{}', ['http_code' => 403]));
        $client = new DeviceAuthClient($http);

        static::assertNull($client->pollOnce('dev-1', 'ABCD-1234'));
    }

    public function testPollOnceReadyReturnsCodes(): void
    {
        $http = new MockHttpClient(new MockResponse((string) json_encode([
            'authorization_code' => 'auth-code',
            'code_verifier' => 'verifier',
            'code_challenge' => 'challenge',
        ], \JSON_THROW_ON_ERROR), ['http_code' => 200]));

        $client = new DeviceAuthClient($http);
        $result = $client->pollOnce('dev-1', 'ABCD-1234');

        static::assertNotNull($result);
        static::assertSame('auth-code', $result['authorizationCode']);
        static::assertSame('verifier', $result['codeVerifier']);
    }

    public function testExchangeAuthorizationCode(): void
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            static::assertStringContainsString('/oauth/token', $url);
            parse_str($options['body'] ?? '', $form);
            static::assertSame('authorization_code', $form['grant_type']);
            static::assertSame('auth-code', $form['code']);
            static::assertSame('verifier', $form['code_verifier']);

            $idPayload = [
                'email' => 'user@example.com',
                'exp' => time() + 3600,
                'https://api.openai.com/auth' => [
                    'chatgpt_account_id' => 'acc_1',
                    'chatgpt_plan_type' => 'pro',
                ],
            ];
            $idToken = $this->fakeJwt($idPayload);

            return new MockResponse((string) json_encode([
                'access_token' => 'access-xyz',
                'refresh_token' => 'refresh-xyz',
                'id_token' => $idToken,
                'expires_in' => 3600,
            ], \JSON_THROW_ON_ERROR), ['http_code' => 200]);
        });

        $client = new DeviceAuthClient($http);
        $creds = $client->exchangeAuthorizationCode('auth-code', 'verifier');

        static::assertSame('access-xyz', $creds->accessToken);
        static::assertSame('refresh-xyz', $creds->refreshToken);
        static::assertSame('user@example.com', $creds->email);
        static::assertSame('acc_1', $creds->accountId);
        static::assertSame('pro', $creds->planType);
    }

    public function testStartThrowsOnHttpError(): void
    {
        $http = new MockHttpClient(new MockResponse('nope', ['http_code' => 500]));
        $client = new DeviceAuthClient($http);

        $this->expectException(AiException::class);
        $client->start();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function fakeJwt(array $payload): string
    {
        $header = rtrim(strtr(base64_encode('{"alg":"none"}'), '+/', '-_'), '=');
        $body = rtrim(strtr(base64_encode((string) json_encode($payload, \JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $header . '.' . $body . '.sig';
    }
}
