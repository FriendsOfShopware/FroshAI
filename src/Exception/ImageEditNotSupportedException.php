<?php declare(strict_types=1);

namespace Frosh\AI\Exception;

final class ImageEditNotSupportedException extends AiException
{
    public function __construct(string $providerId, string $reason = '')
    {
        $message = \sprintf('Provider "%s" does not support image editing.', $providerId);
        if ($reason !== '') {
            $message .= ' ' . $reason;
        }

        parent::__construct($message);
    }
}
