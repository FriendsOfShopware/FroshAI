<?php declare(strict_types=1);

namespace Frosh\AI\Feature\ProductDescription;

use Frosh\AI\Exception\AiException;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * CRUD for product-description tone presets (system config JSON).
 */
final class ProductDescriptionToneStore
{
    public const CONFIG_TONES = 'FroshAI.config.productDescriptionTones';

    public const CONFIG_DEFAULT = 'FroshAI.config.productDescriptionDefaultTone';

    public function __construct(
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    /**
     * Built-in presets used when the merchant has not saved any custom list.
     *
     * @return list<TonePreset>
     */
    public static function builtInPresets(): array
    {
        return [
            TonePreset::fromArray([
                'id' => 'professional',
                'label' => 'Professional',
                'instruction' => 'Clear, trustworthy, benefit-focused. Neutral brand voice suitable for most catalogs.',
            ]),
            TonePreset::fromArray([
                'id' => 'casual',
                'label' => 'Casual',
                'instruction' => 'Conversational and approachable. Prefer second person (“you”), short sentences, light warmth.',
            ]),
            TonePreset::fromArray([
                'id' => 'luxury',
                'label' => 'Luxury',
                'instruction' => 'Elevated and refined. Emphasize craftsmanship, materials, and exclusivity without sounding pretentious.',
            ]),
            TonePreset::fromArray([
                'id' => 'technical',
                'label' => 'Technical',
                'instruction' => 'Precise and factual. Highlight specs, materials, and functional details; avoid marketing fluff.',
            ]),
            TonePreset::fromArray([
                'id' => 'playful',
                'label' => 'Playful',
                'instruction' => 'Energetic and witty. Keep it fun while remaining clear about product benefits.',
            ]),
        ];
    }

    /**
     * @return list<TonePreset>
     */
    public function all(?string $salesChannelId = null): array
    {
        $raw = $this->systemConfigService->get(self::CONFIG_TONES, $salesChannelId);
        $presets = $this->decode($raw);
        if ($presets === []) {
            return self::builtInPresets();
        }

        return $presets;
    }

    public function get(string $id, ?string $salesChannelId = null): ?TonePreset
    {
        $id = TonePreset::normalizeId($id);
        foreach ($this->all($salesChannelId) as $preset) {
            if ($preset->id === $id) {
                return $preset;
            }
        }

        return null;
    }

    public function defaultId(?string $salesChannelId = null): string
    {
        $configured = trim($this->systemConfigService->getString(self::CONFIG_DEFAULT, $salesChannelId));
        $all = $this->all($salesChannelId);
        $ids = array_map(static fn (TonePreset $p): string => $p->id, $all);

        if ($configured !== '' && \in_array(TonePreset::normalizeId($configured), $ids, true)) {
            return TonePreset::normalizeId($configured);
        }

        return $all[0]->id ?? 'professional';
    }

    public function default(?string $salesChannelId = null): TonePreset
    {
        $id = $this->defaultId($salesChannelId);
        $preset = $this->get($id, $salesChannelId);
        if ($preset !== null) {
            return $preset;
        }

        $all = $this->all($salesChannelId);

        return $all[0] ?? TonePreset::fromArray(['id' => 'professional', 'label' => 'Professional', 'instruction' => 'Professional']);
    }

    /**
     * @param list<array<string, mixed>|TonePreset> $tones
     */
    public function save(array $tones, ?string $defaultId = null, ?string $salesChannelId = null): void
    {
        $presets = [];
        $seen = [];

        foreach ($tones as $row) {
            $preset = $row instanceof TonePreset ? $row : TonePreset::fromArray(\is_array($row) ? $row : []);
            if (isset($seen[$preset->id])) {
                throw new AiException(\sprintf('Duplicate tone id "%s".', $preset->id));
            }
            if (trim($preset->label) === '') {
                throw new AiException('Each tone needs a label.');
            }
            $seen[$preset->id] = true;
            $presets[] = $preset;
        }

        if ($presets === []) {
            throw new AiException('At least one tone preset is required.');
        }

        $default = $defaultId !== null && $defaultId !== ''
            ? TonePreset::normalizeId($defaultId)
            : $presets[0]->id;

        if (!isset($seen[$default])) {
            $default = $presets[0]->id;
        }

        $this->systemConfigService->set(
            self::CONFIG_TONES,
            array_map(static fn (TonePreset $p): array => $p->toArray(), $presets),
            $salesChannelId,
        );
        $this->systemConfigService->set(self::CONFIG_DEFAULT, $default, $salesChannelId);
    }

    public function resetToBuiltIn(?string $salesChannelId = null): void
    {
        $this->systemConfigService->set(self::CONFIG_TONES, null, $salesChannelId);
        $this->systemConfigService->set(self::CONFIG_DEFAULT, 'professional', $salesChannelId);
    }

    /**
     * @return list<array{id: string, label: string, instruction: string}>
     */
    public function toPublicList(?string $salesChannelId = null): array
    {
        return array_map(
            static fn (TonePreset $preset): array => $preset->toArray(),
            $this->all($salesChannelId),
        );
    }

    /**
     * @return list<TonePreset>
     */
    private function decode(mixed $raw): array
    {
        if (\is_string($raw) && $raw !== '') {
            try {
                $raw = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return [];
            }
        }

        if (!\is_array($raw)) {
            return [];
        }

        $presets = [];
        foreach ($raw as $row) {
            if (!\is_array($row)) {
                continue;
            }
            try {
                $presets[] = TonePreset::fromArray($row);
            } catch (\Throwable) {
                continue;
            }
        }

        // Deduplicate by id (first wins).
        $unique = [];
        $out = [];
        foreach ($presets as $preset) {
            if (isset($unique[$preset->id])) {
                continue;
            }
            $unique[$preset->id] = true;
            $out[] = $preset;
        }

        return $out;
    }
}
