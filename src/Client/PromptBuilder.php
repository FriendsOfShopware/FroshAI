<?php declare(strict_types=1);

namespace Frosh\AI\Client;

use Frosh\AI\Enum\Capability;
use Frosh\AI\Enum\MessageRole;
use Frosh\AI\Message\ChatMessage;
use Frosh\AI\Model\ModelPreference;
use Frosh\AI\Request\ChatRequest;
use Frosh\AI\Request\ImageInput;
use Frosh\AI\Request\ImageRequest;
use Frosh\AI\Response\ChatResponse;
use Frosh\AI\Response\ImageResponse;

/**
 * Fluent prompt API inspired by WordPress AI's prompt builder,
 * but typed and backed by immutable {@see ChatRequest} / {@see ImageRequest}.
 *
 * @example
 *  $title = $ai->prompt($content)
 *      ->system($instruction)
 *      ->prefer('openai', 'gpt-4o')
 *      ->prefer('anthropic', 'claude-sonnet-4-6')
 *      ->temperature(0.4)
 *      ->generateText();
 *
 *  $image = $ai->prompt('Product photo of a red sneaker on white')
 *      ->prefer('openai', 'gpt-image-1')
 *      ->imageSize('1024x1024')
 *      ->generateImage();
 */
final class PromptBuilder
{
    /**
     * @var list<ChatMessage>
     */
    private array $messages = [];

    private ?string $provider = null;

    private ?string $model = null;

    private ModelPreference $preferences;

    private Capability $capability = Capability::TextGeneration;

    private ?float $temperature = null;

    private ?int $maxTokens = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $responseSchema = null;

    private int $candidateCount = 1;

    private string $imageSize = '1024x1024';

    private ?string $imageQuality = null;

    private string $imageResponseFormat = ImageRequest::FORMAT_B64;

    /**
     * @var list<ImageInput>
     */
    private array $sourceImages = [];

    private ?ImageInput $mask = null;

    /**
     * @var array<string, mixed>
     */
    private array $metadata = [];

    public function __construct(
        private readonly AiClient $client,
        ?string $userPrompt = null,
    ) {
        $this->preferences = new ModelPreference();

        if ($userPrompt !== null && $userPrompt !== '') {
            $this->messages[] = ChatMessage::user($userPrompt);
        }
    }

    public function system(string $instruction): self
    {
        // Keep a single system message at the front.
        $this->messages = array_values(array_filter(
            $this->messages,
            static fn (ChatMessage $message): bool => $message->role !== MessageRole::System,
        ));
        array_unshift($this->messages, ChatMessage::system($instruction));

        return $this;
    }

    public function user(string $content): self
    {
        $this->messages[] = ChatMessage::user($content);

        return $this;
    }

    public function assistant(string $content): self
    {
        $this->messages[] = ChatMessage::assistant($content);

        return $this;
    }

    public function message(ChatMessage $message): self
    {
        $this->messages[] = $message;

        return $this;
    }

    public function usingProvider(string $providerId): self
    {
        $this->provider = $providerId;

        return $this;
    }

    public function usingModel(string $modelId): self
    {
        $this->model = $modelId;

        return $this;
    }

    /**
     * Append an ordered preference (first preferred first).
     */
    public function prefer(string $providerId, string $modelId): self
    {
        $this->preferences = new ModelPreference(array_merge(
            $this->preferences->entries,
            [['provider' => $providerId, 'model' => $modelId]],
        ));

        return $this;
    }

    /**
     * @param list<array{0: string, 1: string}|array{provider: string, model: string}> $pairs
     */
    public function preferModels(array $pairs): self
    {
        $this->preferences = ModelPreference::of(array_merge($this->preferences->entries, $pairs));

        return $this;
    }

    /**
     * Declare which modality this call needs. Shop defaults and preference filtering
     * use this (e.g. text vs image). Defaults to {@see Capability::TextGeneration}.
     */
    public function requireCapability(Capability $capability): self
    {
        $this->capability = $capability;

        return $this;
    }

    public function temperature(float $temperature): self
    {
        $this->temperature = $temperature;

        return $this;
    }

    public function maxTokens(int $maxTokens): self
    {
        $this->maxTokens = $maxTokens;

        return $this;
    }

    /**
     * @param array<string, mixed> $schema JSON Schema (optionally wrapped with name/schema/strict)
     */
    public function asJson(array $schema): self
    {
        $this->responseSchema = $schema;

        return $this;
    }

    public function candidates(int $count): self
    {
        $this->candidateCount = max(1, $count);

        return $this;
    }

    /**
     * Image size for {@see generateImage()} (e.g. 1024x1024, 1024x1792).
     */
    public function imageSize(string $size): self
    {
        $this->imageSize = $size;

        return $this;
    }

    /**
     * Image quality hint (model-specific: standard/hd for DALL·E 3, low/medium/high for gpt-image).
     */
    public function imageQuality(string $quality): self
    {
        $this->imageQuality = $quality;

        return $this;
    }

    /**
     * @param ImageRequest::FORMAT_* $format
     */
    public function imageResponseFormat(string $format): self
    {
        $this->imageResponseFormat = $format;

        return $this;
    }

    /**
     * Add a source image for edit (image + instruction → image).
     * Call once or multiple times (Gemini multi-ref; OpenAI uses the first).
     */
    public function withSourceImage(ImageInput|string $image, string $mimeType = 'image/png'): self
    {
        $this->sourceImages[] = $image instanceof ImageInput
            ? $image
            : ImageInput::fromBase64($image, $mimeType);

        return $this;
    }

    /**
     * @param list<ImageInput|string> $images
     */
    public function withSourceImages(array $images): self
    {
        foreach ($images as $image) {
            $this->withSourceImage($image);
        }

        return $this;
    }

    public function withMask(ImageInput|string $mask, string $mimeType = 'image/png'): self
    {
        $this->mask = $mask instanceof ImageInput
            ? $mask
            : ImageInput::fromBase64($mask, $mimeType);

        return $this;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function withMetadata(array $metadata): self
    {
        $this->metadata = array_merge($this->metadata, $metadata);

        return $this;
    }

    public function build(): ChatRequest
    {
        if ($this->messages === []) {
            throw new \InvalidArgumentException('PromptBuilder requires at least one message.');
        }

        return new ChatRequest(
            messages: $this->messages,
            model: $this->model,
            provider: $this->provider,
            preferences: $this->preferences,
            capability: $this->capability,
            temperature: $this->temperature,
            maxTokens: $this->maxTokens,
            responseSchema: $this->responseSchema,
            candidateCount: $this->candidateCount,
            metadata: $this->metadata,
        );
    }

    public function buildImageRequest(): ImageRequest
    {
        $prompt = $this->imagePromptFromMessages();
        if ($prompt === '') {
            throw new \InvalidArgumentException('PromptBuilder requires a non-empty prompt for image generation.');
        }

        return new ImageRequest(
            prompt: $prompt,
            model: $this->model,
            provider: $this->provider,
            preferences: $this->preferences,
            capability: Capability::ImageGeneration,
            count: max(1, $this->candidateCount),
            size: $this->imageSize,
            quality: $this->imageQuality,
            responseFormat: $this->imageResponseFormat,
            sourceImages: $this->sourceImages,
            mask: $this->mask,
            metadata: $this->metadata,
        );
    }

    public function generate(): ChatResponse
    {
        return $this->client->chat($this->build());
    }

    public function generateText(): string
    {
        $this->capability = Capability::TextGeneration;

        return $this->generate()->content;
    }

    /**
     * @return list<string>
     */
    public function generateTexts(): array
    {
        $response = $this->generate();

        return $response->candidates !== [] ? $response->candidates : [$response->content];
    }

    public function generateImage(): ImageResponse
    {
        $this->capability = Capability::ImageGeneration;

        return $this->client->generateImage($this->buildImageRequest());
    }

    /**
     * Edit source image(s) with the prompt as instruction.
     * Requires at least one {@see withSourceImage()}.
     */
    public function editImage(): ImageResponse
    {
        if ($this->sourceImages === []) {
            throw new \InvalidArgumentException('editImage() requires withSourceImage() / withSourceImages().');
        }

        return $this->generateImage();
    }

    private function imagePromptFromMessages(): string
    {
        $parts = [];
        foreach ($this->messages as $message) {
            if ($message->role === MessageRole::System) {
                continue;
            }
            $content = trim($message->content);
            if ($content !== '') {
                $parts[] = $content;
            }
        }

        return trim(implode("\n\n", $parts));
    }
}
