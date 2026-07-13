<?php declare(strict_types=1);

namespace Frosh\AI\Exception;

final class ProviderNotConfiguredException extends AiException
{
    public function __construct(string $providerId)
    {
        parent::__construct(\sprintf('AI provider "%s" is not configured (missing credentials).', $providerId));
    }
}
