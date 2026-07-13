<?php declare(strict_types=1);

namespace Frosh\AI\Exception;

final class NoProviderAvailableException extends AiException
{
    /**
     * @param list<string> $tried
     */
    public function __construct(array $tried = [])
    {
        $suffix = $tried === []
            ? 'No AI providers are configured.'
            : \sprintf('Tried: %s.', implode(', ', $tried));

        parent::__construct('No available AI provider for this request. ' . $suffix);
    }
}
