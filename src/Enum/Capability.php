<?php declare(strict_types=1);

namespace Frosh\AI\Enum;

/**
 * Capabilities a model/provider may expose.
 * Derived from models.dev modalities + flags (tool_call, structured_output, reasoning, image output).
 */
enum Capability: string
{
    case TextGeneration = 'text_generation';
    case Vision = 'vision';
    case ImageGeneration = 'image_generation';
    case Embeddings = 'embeddings';
    case ToolCalling = 'tool_calling';
    case StructuredOutput = 'structured_output';
    case Reasoning = 'reasoning';
    case Temperature = 'temperature';
}
