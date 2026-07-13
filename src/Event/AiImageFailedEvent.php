<?php declare(strict_types=1);

namespace Frosh\AI\Event;

use Frosh\AI\Request\ImageRequest;
use Symfony\Contracts\EventDispatcher\Event;

final class AiImageFailedEvent extends Event
{
    public function __construct(
        private readonly ImageRequest $request,
        private readonly \Throwable $exception,
        private readonly float $durationMs,
    ) {
    }

    public function getRequest(): ImageRequest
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
