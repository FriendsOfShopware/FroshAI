<?php declare(strict_types=1);

namespace Frosh\AI\Feature\ProductDescription;

/**
 * Merchant-defined writing tone for product description generation.
 */
final readonly class TonePreset
{
    public function __construct(
        public string $id,
        public string $label,
        public string $instruction,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $id = self::normalizeId((string) ($data['id'] ?? $data['label'] ?? 'tone'));
        $label = trim((string) ($data['label'] ?? $id));
        if ($label === '') {
            $label = $id;
        }

        $instruction = trim((string) ($data['instruction'] ?? ''));
        if ($instruction === '') {
            $instruction = $label;
        }

        return new self($id, $label, $instruction);
    }

    /**
     * @return array{id: string, label: string, instruction: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'instruction' => $this->instruction,
        ];
    }

    public static function normalizeId(string $raw): string
    {
        $slug = strtolower(trim($raw));
        $slug = preg_replace('/[^a-z0-9_\-]+/', '-', $slug) ?? 'tone';
        $slug = trim($slug, '-_');

        return $slug !== '' ? $slug : 'tone';
    }
}
