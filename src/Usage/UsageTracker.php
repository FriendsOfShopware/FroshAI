<?php declare(strict_types=1);

namespace Frosh\AI\Usage;

use Frosh\AI\Entity\UsageLog\UsageLogDefinition;
use Frosh\AI\Event\AiChatAfterEvent;
use Frosh\AI\Event\AiChatFailedEvent;
use Frosh\AI\Event\AiImageAfterEvent;
use Frosh\AI\Event\AiImageFailedEvent;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Persists AI usage rows from chat/image success and failure events.
 */
final class UsageTracker implements EventSubscriberInterface
{
    /**
     * @param EntityRepository<\Frosh\AI\Entity\UsageLog\UsageLogEntity> $usageLogRepository
     */
    public function __construct(
        private readonly EntityRepository $usageLogRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            AiChatAfterEvent::class => 'onChatAfter',
            AiChatFailedEvent::class => 'onChatFailed',
            AiImageAfterEvent::class => 'onImageAfter',
            AiImageFailedEvent::class => 'onImageFailed',
        ];
    }

    public function onChatAfter(AiChatAfterEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        $meta = $this->sanitizeMetadata($request->metadata);

        $this->write([
            'type' => 'chat',
            'status' => 'success',
            'provider' => $response->providerId,
            'model' => $response->model,
            'capability' => $request->capability->value,
            'feature' => $this->stringMeta($meta, 'feature'),
            'sourceExtension' => $this->stringMeta($meta, 'extension'),
            'entity' => $this->stringMeta($meta, 'entity'),
            'entityId' => $this->stringMeta($meta, 'entityId'),
            'durationMs' => round($event->getDurationMs(), 2),
            'promptTokens' => $response->usage->promptTokens,
            'completionTokens' => $response->usage->completionTokens,
            'totalTokens' => $response->usage->totalTokens,
            'errorMessage' => null,
            'metadata' => $meta,
        ]);
    }

    public function onChatFailed(AiChatFailedEvent $event): void
    {
        $request = $event->getRequest();
        $meta = $this->sanitizeMetadata($request->metadata);

        $this->write([
            'type' => 'chat',
            'status' => 'failed',
            'provider' => $request->resolvedProvider(),
            'model' => $request->resolvedModel(),
            'capability' => $request->capability->value,
            'feature' => $this->stringMeta($meta, 'feature'),
            'sourceExtension' => $this->stringMeta($meta, 'extension'),
            'entity' => $this->stringMeta($meta, 'entity'),
            'entityId' => $this->stringMeta($meta, 'entityId'),
            'durationMs' => round($event->getDurationMs(), 2),
            'promptTokens' => 0,
            'completionTokens' => 0,
            'totalTokens' => 0,
            'errorMessage' => $this->truncateError($event->getException()->getMessage()),
            'metadata' => $meta,
        ]);
    }

    public function onImageAfter(AiImageAfterEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        $meta = $this->sanitizeMetadata($request->metadata);

        $this->write([
            'type' => 'image',
            'status' => 'success',
            'provider' => $response->providerId,
            'model' => $response->model,
            'capability' => $request->capability->value,
            'feature' => $this->stringMeta($meta, 'feature'),
            'sourceExtension' => $this->stringMeta($meta, 'extension'),
            'entity' => $this->stringMeta($meta, 'entity'),
            'entityId' => $this->stringMeta($meta, 'entityId'),
            'durationMs' => round($event->getDurationMs(), 2),
            'promptTokens' => 0,
            'completionTokens' => 0,
            'totalTokens' => 0,
            'errorMessage' => null,
            'metadata' => array_merge($meta, [
                'imageCount' => \count($response->images),
                'size' => $request->size,
                'mode' => $request->mode(),
                'sourceImageCount' => \count($request->sourceImages),
            ]),
        ]);
    }

    public function onImageFailed(AiImageFailedEvent $event): void
    {
        $request = $event->getRequest();
        $meta = $this->sanitizeMetadata($request->metadata);

        $this->write([
            'type' => 'image',
            'status' => 'failed',
            'provider' => $request->resolvedProvider(),
            'model' => $request->resolvedModel(),
            'capability' => $request->capability->value,
            'feature' => $this->stringMeta($meta, 'feature'),
            'sourceExtension' => $this->stringMeta($meta, 'extension'),
            'entity' => $this->stringMeta($meta, 'entity'),
            'entityId' => $this->stringMeta($meta, 'entityId'),
            'durationMs' => round($event->getDurationMs(), 2),
            'promptTokens' => 0,
            'completionTokens' => 0,
            'totalTokens' => 0,
            'errorMessage' => $this->truncateError($event->getException()->getMessage()),
            'metadata' => array_merge($meta, [
                'size' => $request->size,
                'mode' => $request->mode(),
                'sourceImageCount' => \count($request->sourceImages),
            ]),
        ]);
    }

    /**
     * @param array{
     *     type: string,
     *     status: string,
     *     provider: ?string,
     *     model: ?string,
     *     capability: ?string,
     *     feature: ?string,
     *     sourceExtension: ?string,
     *     entity: ?string,
     *     entityId: ?string,
     *     durationMs: float|null,
     *     promptTokens: int,
     *     completionTokens: int,
     *     totalTokens: int,
     *     errorMessage: ?string,
     *     metadata: array<string, mixed>
     * } $row
     */
    private function write(array $row): void
    {
        try {
            $this->usageLogRepository->create([
                [
                    'id' => Uuid::randomHex(),
                    'type' => $row['type'],
                    'status' => $row['status'],
                    'provider' => $this->truncate($row['provider'], 128),
                    'model' => $this->truncate($row['model'], 255),
                    'capability' => $this->truncate($row['capability'], 64),
                    'feature' => $this->truncate($row['feature'], 128),
                    'sourceExtension' => $this->truncate($row['sourceExtension'], 128),
                    'entity' => $this->truncate($row['entity'], 64),
                    'entityId' => $this->truncate($row['entityId'], 64),
                    'durationMs' => $row['durationMs'],
                    'promptTokens' => max(0, $row['promptTokens']),
                    'completionTokens' => max(0, $row['completionTokens']),
                    'totalTokens' => max(0, $row['totalTokens']),
                    'errorMessage' => $row['errorMessage'],
                    'metadata' => $row['metadata'] !== [] ? $row['metadata'] : null,
                ],
            ], Context::createDefaultContext());
        } catch (\Throwable $e) {
            // Never break AI calls because of logging.
            $this->logger->warning('Frosh AI usage log write failed: {message}', [
                'message' => $e->getMessage(),
                'entity' => UsageLogDefinition::ENTITY_NAME,
            ]);
        }
    }

    /**
     * Keep only small, non-sensitive context keys (no full prompts).
     *
     * @param array<string, mixed> $metadata
     *
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        $allowed = [
            'extension', 'feature', 'entity', 'entityId', 'language', 'languageId',
            'tone', 'toneLabel', 'size', 'imageCount',
        ];
        $out = [];
        foreach ($allowed as $key) {
            if (!\array_key_exists($key, $metadata)) {
                continue;
            }
            $value = $metadata[$key];
            if (\is_string($value) || is_numeric($value) || \is_bool($value) || $value === null) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function stringMeta(array $meta, string $key): ?string
    {
        $value = $meta[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }

        return \is_string($value) || is_numeric($value) ? (string) $value : null;
    }

    private function truncateError(string $message): string
    {
        $message = trim($message);
        if (mb_strlen($message) <= 1000) {
            return $message;
        }

        return mb_substr($message, 0, 997) . '…';
    }

    private function truncate(?string $value, int $max): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (mb_strlen($value) <= $max) {
            return $value;
        }

        return mb_substr($value, 0, $max);
    }
}
