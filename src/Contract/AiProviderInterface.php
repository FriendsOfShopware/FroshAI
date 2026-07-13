<?php declare(strict_types=1);

namespace Frosh\AI\Contract;

use Frosh\AI\Enum\Capability;
use Frosh\AI\Model\ProviderDescriptor;

/**
 * A configured AI backend (OpenAI, Anthropic, OpenRouter, …).
 *
 * Providers are discovered via the `frosh_ai.provider` service tag.
 * Features never depend on a concrete provider — only on {@see LlmClientInterface}
 * obtained through {@see \Frosh\AI\Client\AiClient}.
 *
 * Admin UI uses {@see getDescriptor()} + {@see getAdminStatus()} so the list/detail
 * shell stays provider-agnostic when new backends are added.
 */
interface AiProviderInterface
{
    /**
     * Stable id used in config, preferences and models.dev (e.g. "openai").
     */
    public function getId(): string;

    /**
     * Human-readable label for admin UI.
     */
    public function getName(): string;

    /**
     * Whether credentials (and optional base URL) are present.
     */
    public function isConfigured(?string $salesChannelId = null): bool;

    /**
     * Transport for chat (and later embeddings / images) against this provider.
     *
     * @throws \Frosh\AI\Exception\ProviderNotConfiguredException
     */
    public function getClient(): LlmClientInterface;

    /**
     * High-level capabilities this provider can fulfil when configured.
     *
     * @return list<Capability>
     */
    public function getCapabilities(): array;

    /**
     * Static metadata for the admin provider list / detail shell.
     */
    public function getDescriptor(): ProviderDescriptor;

    /**
     * Dynamic status for the admin list (configured flags, summary, auth mode).
     * Must never include secrets (API keys, tokens).
     *
     * @return array<string, mixed>
     */
    public function getAdminStatus(?string $salesChannelId = null): array;
}
