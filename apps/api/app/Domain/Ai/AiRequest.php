<?php

declare(strict_types=1);

namespace App\Domain\Ai;

/**
 * One request to a language model, provider-neutral.
 *
 * `attachments` are base64 files sent with the last user message (PDF
 * documents for the curriculum builder, images for photo questions).
 */
final readonly class AiRequest
{
    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages
     * @param  list<array{mime: string, data: string, name?: string}>  $attachments
     */
    public function __construct(
        public string $purpose,
        public string $system,
        public array $messages,
        public array $attachments = [],
        public int $maxTokens = 2000,
        public bool $json = false,
        public ?int $learnerId = null,
        public ?string $preferProvider = null,
    ) {}

    public static function single(string $purpose, string $system, string $user, bool $json = false, int $maxTokens = 2000): self
    {
        return new self($purpose, $system, [['role' => 'user', 'content' => $user]], json: $json, maxTokens: $maxTokens);
    }
}
