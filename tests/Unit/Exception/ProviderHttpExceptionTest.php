<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Exception;

use Frosh\AI\Exception\ProviderHttpException;
use PHPUnit\Framework\TestCase;

final class ProviderHttpExceptionTest extends TestCase
{
    public function testMessageIncludesOpenAiError(): void
    {
        $e = new ProviderHttpException('openai', 400, (string) json_encode([
            'error' => [
                'message' => 'Unsupported parameter: temperature',
                'code' => 'unsupported_parameter',
                'type' => 'invalid_request_error',
            ],
        ], \JSON_THROW_ON_ERROR));

        static::assertStringContainsString('HTTP 400', $e->getMessage());
        static::assertStringContainsString('Unsupported parameter: temperature', $e->getMessage());
        static::assertStringContainsString('unsupported_parameter', $e->getMessage());
    }
}
