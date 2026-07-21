<?php declare(strict_types=1);

namespace Frosh\AI\Message;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

final class BulkGenerateMessage implements AsyncMessageInterface
{
    public function __construct(
        private readonly string $jobId,
    ) {
    }

    public function getJobId(): string
    {
        return $this->jobId;
    }
}
