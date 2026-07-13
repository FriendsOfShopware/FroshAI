<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Auth;

use Frosh\AI\Auth\JwtClaims;
use PHPUnit\Framework\TestCase;

final class JwtClaimsTest extends TestCase
{
    public function testDecodeAndChatgptProfile(): void
    {
        $payload = [
            'email' => 'merchant@example.com',
            'exp' => 1700000000,
            'https://api.openai.com/auth' => [
                'chatgpt_account_id' => 'acct_123',
                'chatgpt_plan_type' => 'plus',
                'chatgpt_account_is_fedramp' => false,
            ],
        ];

        $jwt = $this->fakeJwt($payload);
        $profile = JwtClaims::chatgptProfile($jwt, $jwt);

        static::assertSame('merchant@example.com', $profile['email']);
        static::assertSame('acct_123', $profile['accountId']);
        static::assertSame('plus', $profile['planType']);
        static::assertFalse($profile['isFedramp']);
        static::assertSame(1700000000, $profile['exp']);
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
