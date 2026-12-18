<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use JsonException;

final readonly class AiResponse
{
    public function __construct(
        public string $text,
        public string $provider,
        public string $model,
        public int $inputTokens,
        public int $outputTokens,
        public int $costMicroCents = 0,
    ) {}

    /**
     * The JSON object in the reply (models sometimes wrap it in a code fence).
     *
     * @return array<mixed>
     *
     * @throws AiException
     */
    public function json(): array
    {
        $text = trim($this->text);
        if (preg_match('/```(?:json)?\s*(.+?)```/s', $text, $m) === 1) {
            $text = trim($m[1]);
        }
        $start = strcspn($text, '{[');
        $text = substr($text, $start);
        try {
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AiException('The AI reply was not valid JSON.');
        }

        return is_array($decoded) ? $decoded : throw new AiException('The AI reply was not a JSON object.');
    }
}
