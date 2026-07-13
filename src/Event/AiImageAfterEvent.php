<?php declare(strict_types=1);

namespace Frosh\AI\Event;

use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ImageResponse;
use Symfony\Contracts\EventDispatcher\Event;

final class AiImageAfterEvent extends Event
{
    public function __construct(
        private readonly ImageRequest $request,
        private readonly ImageResponse $response,
        private readonly float $durationMs,
    ) {
    }

    public function getRequest(): ImageRequest
    {
        return $this->request;
    }

    public function getResponse(): ImageResponse
    {
        return $this->response;
    }

    public function getDurationMs(): float
    {
        return $this->durationMs;
    }
}
