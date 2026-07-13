<?php declare(strict_types=1);

namespace Frosh\AI\Event;

use Frosh\AI\Request\ChatRequest;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched before a chat request is sent to a provider.
 * Listeners may replace the request (e.g. inject guidelines, shop context).
 */
final class AiChatBeforeEvent extends Event
{
    public function __construct(
        private ChatRequest $request,
    ) {
    }

    public function getRequest(): ChatRequest
    {
        return $this->request;
    }

    public function setRequest(ChatRequest $request): void
    {
        $this->request = $request;
    }
}
