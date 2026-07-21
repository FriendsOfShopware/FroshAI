<?php declare(strict_types=1);

namespace Frosh\AI\Response;

/**
 * Typed wrapper around a {@see ChatResponse} for structured (JSON Schema) output.
 *
 * Exposes the decoded payload alongside the raw response and a validity state,
 * so callers never have to hand-roll json_decode / fence-stripping themselves.
 */
final readonly class StructuredResponse
{
    /**
     * @param array<mixed> $data decoded JSON payload (empty when invalid)
     */
    public function __construct(
        public array $data,
        public ChatResponse $raw,
        public ?string $error = null,
    ) {
    }

    public static function invalid(ChatResponse $raw, string $error): self
    {
        return new self([], $raw, $error);
    }

    public function isValid(): bool
    {
        return $this->error === null;
    }

    /**
     * Convenience accessor for a single key of the decoded payload.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }
}
