<?php declare(strict_types=1);

namespace Frosh\AI\Message;

use Frosh\AI\Enum\MessageRole;

final readonly class ChatMessage
{
    public function __construct(
        public MessageRole $role,
        public string $content,
        public ?string $name = null,
        public ?string $toolCallId = null,
    ) {
    }

    public static function system(string $content): self
    {
        return new self(MessageRole::System, $content);
    }

    public static function user(string $content): self
    {
        return new self(MessageRole::User, $content);
    }

    public static function assistant(string $content): self
    {
        return new self(MessageRole::Assistant, $content);
    }

    /**
     * OpenAI-compatible message payload.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $payload = [
            'role' => $this->role->value,
            'content' => $this->content,
        ];

        if ($this->name !== null) {
            $payload['name'] = $this->name;
        }

        if ($this->toolCallId !== null) {
            $payload['tool_call_id'] = $this->toolCallId;
        }

        return $payload;
    }
}
