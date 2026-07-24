<?php declare(strict_types=1);

namespace Frosh\AI\Client;

use Frosh\AI\Contract\AiProviderInterface;
use Frosh\AI\Contract\ModelCatalogInterface;
use Frosh\AI\Enum\Capability;
use Frosh\AI\Event\AiChatAfterEvent;
use Frosh\AI\Event\AiChatBeforeEvent;
use Frosh\AI\Event\AiChatFailedEvent;
use Frosh\AI\Event\AiImageAfterEvent;
use Frosh\AI\Event\AiImageBeforeEvent;
use Frosh\AI\Event\AiImageFailedEvent;
use Frosh\AI\Exception\AiException;
use Frosh\AI\Feature\FeatureFlags;
use Frosh\AI\Feature\FeatureId;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;
use Frosh\AI\Response\StructuredResponse;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Public application-facing entry point for AI calls.
 *
 * Other Shopware plugins should inject this service (or alias `frosh_ai.client`)
 * and never call vendor APIs or read Frosh AI config keys directly.
 *
 * @see PromptBuilder
 */
final class AiClient
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly ModelResolver $resolver,
        private readonly ModelCatalogInterface $catalog,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly FeatureFlags $featureFlags,
    ) {
    }

    public function prompt(?string $userPrompt = null): PromptBuilder
    {
        return new PromptBuilder($this, $userPrompt);
    }

    public function chat(ChatRequest $request): ChatResponse
    {
        $before = new AiChatBeforeEvent($request);
        $this->eventDispatcher->dispatch($before);
        $request = $before->getRequest();

        $started = hrtime(true);

        try {
            $resolved = $this->resolver->resolve($request);

            $effective = new ChatRequest(
                messages: $request->messages,
                model: $resolved['model'],
                provider: $resolved['provider'],
                preferences: $request->preferences,
                capability: $request->capability,
                temperature: $request->temperature,
                maxTokens: $request->maxTokens,
                responseSchema: $request->responseSchema,
                candidateCount: $request->candidateCount,
                metadata: $request->metadata,
            );

            $response = $this->providers->get($resolved['provider'])->getClient()->chat($effective);
        } catch (\Throwable $exception) {
            $durationMs = (hrtime(true) - $started) / 1_000_000;
            $this->eventDispatcher->dispatch(new AiChatFailedEvent($request, $exception, $durationMs));

            throw $exception;
        }

        $durationMs = (hrtime(true) - $started) / 1_000_000;
        $this->eventDispatcher->dispatch(new AiChatAfterEvent($effective, $response, $durationMs));

        return $response;
    }

    /**
     * Request a validated JSON payload from the model without hand-rolling
     * schema plumbing. The schema is passed through to the provider
     * (OpenAI `response_format: json_schema`, Gemini `responseSchema`), the
     * returned content is unfenced/decoded, and wrapped in a typed result.
     *
     * Invalid or unparseable output does not throw — inspect
     * {@see StructuredResponse::isValid()} / {@see StructuredResponse::$error}.
     *
     * @param list<\Frosh\AI\Message\ChatMessage> $messages
     * @param array<string, mixed> $schema JSON Schema (optionally wrapped with name/schema/strict)
     * @param array<string, mixed> $options optional overrides: model, provider,
     *                                      temperature, maxTokens, metadata
     */
    public function chatStructured(array $messages, array $schema, array $options = []): StructuredResponse
    {
        $request = new ChatRequest(
            messages: $messages,
            model: isset($options['model']) ? (string) $options['model'] : null,
            provider: isset($options['provider']) ? (string) $options['provider'] : null,
            capability: Capability::StructuredOutput,
            temperature: isset($options['temperature']) ? (float) $options['temperature'] : null,
            maxTokens: isset($options['maxTokens']) ? (int) $options['maxTokens'] : null,
            responseSchema: $schema,
            metadata: isset($options['metadata']) && \is_array($options['metadata']) ? $options['metadata'] : [],
        );

        $response = $this->chat($request);

        $parser = new StructuredOutputParser();
        $parsed = $parser->parse($response->content);

        if ($parsed['error'] !== null || $parsed['data'] === null) {
            return StructuredResponse::invalid(
                $response,
                $parsed['error'] ?? 'Could not extract valid JSON from provider response.',
            );
        }

        $schemaError = $parser->matchesSchema($parsed['data'], $schema);
        if ($schemaError !== null) {
            return StructuredResponse::invalid($response, $schemaError);
        }

        return new StructuredResponse($parsed['data'], $response);
    }

    public function generateImage(ImageRequest $request): ImageResponse
    {
        if ($request->isEdit()) {
            if (!$this->featureFlags->isEnabled(FeatureId::ImageEdit)) {
                throw new AiException(
                    'Image editing is disabled. Enable it under Settings → Frosh AI → Features.',
                );
            }
        } elseif (!$this->featureFlags->isEnabled(FeatureId::ImageGeneration)) {
            throw new AiException(
                'Image generation is disabled. Enable it under Settings → Frosh AI → Features.',
            );
        }

        $before = new AiImageBeforeEvent($request);
        $this->eventDispatcher->dispatch($before);
        $request = $before->getRequest();

        $started = hrtime(true);

        try {
            $resolved = $this->resolver->resolveImage($request);

            $meta = $request->metadata;
            $meta['mode'] = $request->mode();
            $meta['sourceImageCount'] = \count($request->sourceImages);

            $effective = new ImageRequest(
                prompt: $request->prompt,
                model: $resolved['model'],
                provider: $resolved['provider'],
                preferences: $request->preferences,
                capability: Capability::ImageGeneration,
                count: $request->count,
                size: $request->size,
                quality: $request->quality,
                responseFormat: $request->responseFormat,
                sourceImages: $request->sourceImages,
                mask: $request->mask,
                metadata: $meta,
            );

            $response = $this->providers->get($resolved['provider'])->getClient()->generateImage($effective);
        } catch (\Throwable $exception) {
            $durationMs = (hrtime(true) - $started) / 1_000_000;
            $this->eventDispatcher->dispatch(new AiImageFailedEvent($request, $exception, $durationMs));

            throw $exception;
        }

        $durationMs = (hrtime(true) - $started) / 1_000_000;
        $this->eventDispatcher->dispatch(new AiImageAfterEvent($effective, $response, $durationMs));

        return $response;
    }

    /**
     * Alias for {@see generateImage()} when the request includes source images.
     */
    public function editImage(ImageRequest $request): ImageResponse
    {
        if (!$request->isEdit()) {
            throw new AiException('editImage() requires at least one source image on the request.');
        }

        return $this->generateImage($request);
    }

    /**
     * Whether image editing is allowed and a configured provider can generate images.
     * (Edit uses the same image-capable providers; unsupported transports throw at call time.)
     */
    public function isImageEditAvailable(?string $salesChannelId = null): bool
    {
        if (!$this->featureFlags->isEnabled(FeatureId::ImageEdit, $salesChannelId)) {
            return false;
        }

        return $this->hasImageCapableProvider($salesChannelId);
    }

    /**
     * Whether any provider is ready for use (merchant has credentials).
     */
    public function isAvailable(?string $salesChannelId = null): bool
    {
        return $this->providers->configured($salesChannelId) !== [];
    }

    /**
     * Whether image generation is allowed (feature flag) and a provider advertises it.
     */
    public function isImageGenerationAvailable(?string $salesChannelId = null): bool
    {
        if (!$this->featureFlags->isEnabled(FeatureId::ImageGeneration, $salesChannelId)) {
            return false;
        }

        return $this->hasImageCapableProvider($salesChannelId);
    }

    public function featureFlags(): FeatureFlags
    {
        return $this->featureFlags;
    }

    public function getProvider(string $id): AiProviderInterface
    {
        return $this->providers->get($id);
    }

    /**
     * @return array<string, AiProviderInterface>
     */
    public function getConfiguredProviders(?string $salesChannelId = null): array
    {
        return $this->providers->configured($salesChannelId);
    }

    /**
     * @return array<string, AiProviderInterface>
     */
    public function getProviders(): array
    {
        return $this->providers->all();
    }

    public function getCatalog(): ModelCatalogInterface
    {
        return $this->catalog;
    }

    private function hasImageCapableProvider(?string $salesChannelId = null): bool
    {
        foreach ($this->providers->configured($salesChannelId) as $provider) {
            if (\in_array(Capability::ImageGeneration, $provider->getCapabilities(), true)) {
                return true;
            }
        }

        return false;
    }
}
