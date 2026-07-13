<?php declare(strict_types=1);

namespace Frosh\AI\Auth;

/**
 * Lightweight JWT payload decoder (no signature verification).
 * Only used to surface email / plan / account id for admin UI and request headers.
 */
final class JwtClaims
{
    /**
     * @return array<string, mixed>
     */
    public static function decode(string $jwt): array
    {
        $parts = explode('.', $jwt);
        if (\count($parts) < 2) {
            return [];
        }

        $payload = self::base64UrlDecode($parts[1]);
        if ($payload === null) {
            return [];
        }

        try {
            /** @var array<string, mixed> $claims */
            $claims = json_decode($payload, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return $claims;
    }

    public static function exp(string $jwt): ?int
    {
        $claims = self::decode($jwt);
        if (!isset($claims['exp'])) {
            return null;
        }

        return (int) $claims['exp'];
    }

    /**
     * @return array{email: ?string, accountId: ?string, planType: ?string, isFedramp: bool, exp: ?int}
     */
    public static function chatgptProfile(string $idToken, string $accessToken = ''): array
    {
        $idClaims = self::decode($idToken);
        $accessClaims = $accessToken !== '' ? self::decode($accessToken) : [];

        $auth = \is_array($idClaims['https://api.openai.com/auth'] ?? null)
            ? $idClaims['https://api.openai.com/auth']
            : [];
        $profile = \is_array($idClaims['https://api.openai.com/profile'] ?? null)
            ? $idClaims['https://api.openai.com/profile']
            : [];

        $accountId = isset($auth['chatgpt_account_id']) ? (string) $auth['chatgpt_account_id'] : null;
        if ($accountId === null && isset($accessClaims['https://api.openai.com/auth']) && \is_array($accessClaims['https://api.openai.com/auth'])) {
            $accessAuth = $accessClaims['https://api.openai.com/auth'];
            $accountId = isset($accessAuth['chatgpt_account_id']) ? (string) $accessAuth['chatgpt_account_id'] : null;
        }

        $plan = isset($auth['chatgpt_plan_type']) ? (string) $auth['chatgpt_plan_type'] : null;
        $email = isset($idClaims['email']) ? (string) $idClaims['email'] : null;
        if ($email === null && isset($profile['email'])) {
            $email = (string) $profile['email'];
        }

        $isFedramp = !empty($auth['chatgpt_account_is_fedramp']);

        return [
            'email' => $email,
            'accountId' => $accountId,
            'planType' => $plan,
            'isFedramp' => $isFedramp,
            'exp' => self::exp($accessToken !== '' ? $accessToken : $idToken),
        ];
    }

    private static function base64UrlDecode(string $value): ?string
    {
        $remainder = \strlen($value) % 4;
        if ($remainder > 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
