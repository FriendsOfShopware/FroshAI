<?php declare(strict_types=1);

namespace Frosh\AI\Exception;

final class ProviderHttpException extends AiException
{
    public function __construct(
        public readonly string $providerId,
        public readonly int $statusCode,
        public readonly string $responseBody,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            self::buildMessage($providerId, $statusCode, $responseBody),
            $statusCode,
            $previous,
        );
    }

    private static function buildMessage(string $providerId, int $statusCode, string $responseBody): string
    {
        $detail = self::extractErrorDetail($responseBody);
        $base = \sprintf('AI provider "%s" returned HTTP %d.', $providerId, $statusCode);

        return $detail !== null && $detail !== ''
            ? $base . ' ' . $detail
            : $base;
    }

    private static function extractErrorDetail(string $responseBody): ?string
    {
        $trimmed = trim($responseBody);
        if ($trimmed === '') {
            return null;
        }

        try {
            /** @var mixed $decoded */
            $decoded = json_decode($trimmed, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return self::truncate($trimmed);
        }

        if (!\is_array($decoded)) {
            return self::truncate($trimmed);
        }

        // OpenAI: { "error": { "message": "...", "code": "..." } }
        if (isset($decoded['error']) && \is_array($decoded['error'])) {
            $message = isset($decoded['error']['message']) ? (string) $decoded['error']['message'] : '';
            $code = isset($decoded['error']['code']) ? (string) $decoded['error']['code'] : '';
            $type = isset($decoded['error']['type']) ? (string) $decoded['error']['type'] : '';

            $parts = array_filter([$message, $code !== '' ? 'code=' . $code : '', $type !== '' ? 'type=' . $type : '']);

            return $parts !== [] ? implode(' ', $parts) : self::truncate($trimmed);
        }

        if (isset($decoded['detail']) && \is_string($decoded['detail'])) {
            return self::truncate($decoded['detail']);
        }

        if (isset($decoded['message']) && \is_string($decoded['message'])) {
            return self::truncate($decoded['message']);
        }

        return self::truncate($trimmed);
    }

    private static function truncate(string $value, int $max = 500): string
    {
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return \strlen($value) > $max ? substr($value, 0, $max) . '…' : $value;
    }
}
