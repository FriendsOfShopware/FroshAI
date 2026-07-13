<?php declare(strict_types=1);

namespace Frosh\AI\Tests\Unit\Usage;

use Frosh\AI\Enum\Capability;
use Frosh\AI\Event\AiChatAfterEvent;
use Frosh\AI\Event\AiChatFailedEvent;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\TokenUsage;
use Frosh\AI\Usage\UsageTracker;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;

final class UsageTrackerTest extends TestCase
{
    public function testRecordsSuccessfulChat(): void
    {
        $created = null;
        $repo = $this->createMock(EntityRepository::class);
        $repo->expects(static::once())
            ->method('create')
            ->willReturnCallback(static function (array $data, Context $context) use (&$created): void {
                $created = $data[0];
            });

        $tracker = new UsageTracker($repo, new NullLogger());
        $request = new ChatRequest(
            messages: [ChatMessage::user('hi')],
            model: 'gpt-4o',
            provider: 'openai',
            capability: Capability::TextGeneration,
            metadata: [
                'extension' => 'FroshAI',
                'feature' => 'product-description',
                'entity' => 'product',
                'entityId' => 'abc',
                'prompt' => 'should-not-be-stored',
            ],
        );
        $response = new ChatResponse(
            content: 'ok',
            providerId: 'openai',
            model: 'gpt-4o',
            usage: new TokenUsage(10, 5, 15),
        );

        $tracker->onChatAfter(new AiChatAfterEvent($request, $response, 42.5));

        static::assertNotNull($created);
        static::assertSame('chat', $created['type']);
        static::assertSame('success', $created['status']);
        static::assertSame('openai', $created['provider']);
        static::assertSame('gpt-4o', $created['model']);
        static::assertSame('product-description', $created['feature']);
        static::assertSame(15, $created['totalTokens']);
        static::assertSame(42.5, $created['durationMs']);
        static::assertArrayNotHasKey('prompt', $created['metadata'] ?? []);
        static::assertSame('product', $created['metadata']['entity'] ?? null);
    }

    public function testRecordsFailedChatWithoutThrowing(): void
    {
        $created = null;
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('create')->willReturnCallback(static function (array $data) use (&$created): void {
            $created = $data[0];
        });

        $tracker = new UsageTracker($repo, new NullLogger());
        $request = new ChatRequest(
            messages: [ChatMessage::user('hi')],
            provider: 'compat.lm-studio',
            model: 'local',
            metadata: ['feature' => 'playground'],
        );

        $tracker->onChatFailed(new AiChatFailedEvent(
            $request,
            new \RuntimeException('connection refused'),
            12.0,
        ));

        static::assertSame('failed', $created['status']);
        static::assertSame('connection refused', $created['errorMessage']);
        static::assertSame('compat.lm-studio', $created['provider']);
    }

    public function testWriteFailureIsSwallowed(): void
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('create')->willThrowException(new \RuntimeException('db down'));

        $tracker = new UsageTracker($repo, new NullLogger());
        $request = new ChatRequest(messages: [ChatMessage::user('x')], provider: 'openai', model: 'gpt-4o');
        $response = new ChatResponse('ok', 'openai', 'gpt-4o');

        // Must not throw.
        $tracker->onChatAfter(new AiChatAfterEvent($request, $response, 1.0));
        static::assertTrue(true);
    }
}
