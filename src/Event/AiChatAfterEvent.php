<?php declare(strict_types=1);

namespace Frosh\AI\Event;

use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Response\ChatResponse;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched after a successful chat completion.
 * Useful for logging, cost tracking, analytics.
 */
final class AiChatAfterEvent extends Event
{
    public function __construct(
        private readonly ChatRequest $request,
        private readonly ChatResponse $response,
        private readonly float $durationMs,
    ) {
    }

    public function getRequest(): ChatRequest
    {
        return $this->request;
    }

    public function getResponse(): ChatResponse
    {
        return $this->response;
    }

    public function getDurationMs(): float
    {
        return $this->durationMs;
    }
}
