<?php declare(strict_types=1);

namespace Frosh\AI\Model;

/**
 * Ordered preference of provider + model pairs.
 * First configured, healthy match wins at request time.
 */
final readonly class ModelPreference
{
    /**
     * @param list<array{provider: string, model: string}> $entries
     */
    public function __construct(
        public array $entries = [],
    ) {
    }

    /**
     * @param list<array{0: string, 1: string}|array{provider: string, model: string}> $pairs
     */
    public static function of(array $pairs): self
    {
        $entries = [];
        foreach ($pairs as $pair) {
            if (isset($pair['provider'], $pair['model'])) {
                $entries[] = ['provider' => (string) $pair['provider'], 'model' => (string) $pair['model']];
                continue;
            }

            if (isset($pair[0], $pair[1])) {
                $entries[] = ['provider' => (string) $pair[0], 'model' => (string) $pair[1]];
            }
        }

        return new self($entries);
    }

    public function withFirst(string $provider, string $model): self
    {
        return new self(array_merge([['provider' => $provider, 'model' => $model]], $this->entries));
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }
}
