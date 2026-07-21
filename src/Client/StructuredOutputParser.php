<?php declare(strict_types=1);

namespace Frosh\AI\Client;

/**
 * Best-effort extraction of a JSON payload from provider output.
 *
 * Models frequently wrap JSON in markdown fences (```json … ```), add prose
 * around it, or emit leading/trailing whitespace. This parser strips fences
 * and scans for the first decodable JSON object/array without ever throwing.
 */
final class StructuredOutputParser
{
    /**
     * @return array{data: array<mixed>|null, error: string|null}
     */
    public function parse(string $content): array
    {
        $text = trim($content);

        if ($text === '') {
            return ['data' => null, 'error' => 'Provider returned empty content.'];
        }

        $text = $this->stripMarkdownFences($text);

        // Fast path: the whole (unfenced) content is valid JSON.
        $decoded = $this->decode($text);
        if ($decoded !== null) {
            return ['data' => $decoded, 'error' => null];
        }

        // Slow path: find the first balanced {...} or [...] block and decode it.
        $fragment = $this->extractFirstJsonFragment($text);
        if ($fragment !== null) {
            $decoded = $this->decode($fragment);
            if ($decoded !== null) {
                return ['data' => $decoded, 'error' => null];
            }
        }

        return ['data' => null, 'error' => 'Could not extract valid JSON from provider response.'];
    }

    /**
     * Minimal structural validation without a full JSON-Schema validator:
     * the decoded payload must exist and match the schema's top-level type
     * (object/array) when the schema declares one.
     *
     * @param array<mixed> $data
     * @param array<string, mixed> $schema JSON Schema (optionally wrapped with name/schema/strict)
     */
    public function matchesSchema(array $data, array $schema): ?string
    {
        $inner = $schema['schema'] ?? $schema;
        if (!\is_array($inner)) {
            return null;
        }

        $type = $inner['type'] ?? null;
        if (!\is_string($type) || $type === '') {
            return null;
        }

        $isList = array_is_list($data);

        $matches = match ($type) {
            'object' => !$isList || $data === [],
            'array' => $isList,
            default => true,
        };

        if (!$matches) {
            return \sprintf('Decoded JSON top-level type does not match schema type "%s".', $type);
        }

        return null;
    }

    private function stripMarkdownFences(string $text): string
    {
        // Remove a single wrapping fence: ```json\n…\n```
        if (preg_match('/^```(?:json|JSON)?\s*\n(?P<body>[\s\S]*?)\n?```\s*$/', $text, $m) === 1) {
            return trim($m['body']);
        }

        // Otherwise drop fence lines but keep inner content.
        return trim((string) preg_replace('/^```[a-zA-Z]*\s*$/m', '', $text));
    }

    /**
     * @return array<mixed>|null
     */
    private function decode(string $json): ?array
    {
        try {
            $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($decoded) ? $decoded : null;
    }

    /**
     * Locate the first balanced JSON object or array in free text.
     */
    private function extractFirstJsonFragment(string $text): ?string
    {
        $length = \strlen($text);
        $start = null;
        $openChar = '';

        for ($i = 0; $i < $length; ++$i) {
            $char = $text[$i];
            if ($char === '{' || $char === '[') {
                $start = $i;
                $openChar = $char;
                break;
            }
        }

        if ($start === null) {
            return null;
        }

        $closeChar = $openChar === '{' ? '}' : ']';
        $depth = 0;
        $inString = false;
        $escaped = false;

        for ($i = $start; $i < $length; ++$i) {
            $char = $text[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }
                continue;
            }

            if ($char === '"') {
                $inString = true;
                continue;
            }

            if ($char === $openChar) {
                ++$depth;
            } elseif ($char === $closeChar) {
                --$depth;
                if ($depth === 0) {
                    return substr($text, $start, $i - $start + 1);
                }
            }
        }

        return null;
    }
}
