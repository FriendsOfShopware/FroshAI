<?php declare(strict_types=1);

namespace Frosh\AI\Event;

use Frosh\AI\Request\ChatRequest;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched when a chat call fails (provider HTTP error, not configured, etc.).
 * The original exception is re-thrown after this event.
 */
final class AiChatFailedEvent extends Event
{
    public function __construct(
        private readonly ChatRequest $request,
        private readonly \Throwable $exception,
        private readonly float $durationMs,
    ) {
    }

    public function getRequest(): ChatRequest
    {
        return $this->request;
    }

    public function getException(): \Throwable
    {
        return $this->exception;
    }

    public function getDurationMs(): float
    {
        return $this->durationMs;
    }
}
