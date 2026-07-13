<?php declare(strict_types=1);

namespace Frosh\AI\Event;

use Frosh\AI\Request\ImageRequest;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched before an image generation request is sent.
 * Listeners may replace the request (e.g. inject brand style into the prompt).
 */
final class AiImageBeforeEvent extends Event
{
    public function __construct(
        private ImageRequest $request,
    ) {
    }

    public function getRequest(): ImageRequest
    {
        return $this->request;
    }

    public function setRequest(ImageRequest $request): void
    {
        $this->request = $request;
    }
}
