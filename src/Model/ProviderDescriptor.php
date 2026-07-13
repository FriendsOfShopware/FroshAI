<?php declare(strict_types=1);

namespace Frosh\AI\Model;

/**
 * Admin-facing metadata for a provider (list + detail routing).
 * Runtime LLM calls never depend on this — only {@see \Frosh\AI\Contract\AiProviderInterface}.
 */
final readonly class ProviderDescriptor
{
    /**
     * @param list<string> $authMethods e.g. api_key, device, oauth
     * @param list<string> $capabilityLabels
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        public string $icon = 'regular-plug',
        public array $authMethods = ['api_key'],
        public ?string $modelsDevId = null,
        public ?string $docsUrl = null,
        public array $capabilityLabels = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'authMethods' => $this->authMethods,
            'modelsDevId' => $this->modelsDevId ?? $this->id,
            'docsUrl' => $this->docsUrl,
            'capabilityLabels' => $this->capabilityLabels,
        ];
    }
}
