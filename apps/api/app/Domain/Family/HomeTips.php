<?php

declare(strict_types=1);

namespace App\Domain\Family;

use App\Domain\Ai\AiException;
use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Content\Moderation;
use App\Jobs\GenerateHomeTip;
use Illuminate\Support\Facades\DB;

/**
 * "How to help at home" (Sprint 6D): one short, practical tip per topic for
 * parents, written from the published lesson. Fully automatic (S6-5 rules):
 * AI-written and moderation-checked, with a plain tip from the lesson until
 * the AI one exists.
 */
final class HomeTips
{
    public function __construct(private readonly AiGateway $ai, private readonly Moderation $moderation) {}

    public function for(int $topicId, string $title, string $childName, string $language = 'en'): string
    {
        $tip = DB::table('home_tips')->where('topic_id', $topicId)->where('language', $language)->value('tip');
        if (is_string($tip)) {
            return str_replace('{name}', $childName, $tip);
        }
        if ($this->ai->available()) {
            GenerateHomeTip::dispatch($topicId, $language);
        }

        return "Ask {$childName} to teach you one thing about “{$title}”. Explaining it out loud helps it stick, and you’ll hear where they’re unsure.";
    }

    public function generate(int $topicId, string $language): void
    {
        $lesson = DB::table('content_chunks')->where('topic_id', $topicId)->where('kind', 'explanation')->where('language', 'en')->orderBy('id')->limit(4)->pluck('text')->implode("\n");
        $title = (string) DB::table('topics')->where('id', $topicId)->value('title');
        if ($lesson === '') {
            return;
        }
        try {
            $r = $this->ai->complete(AiRequest::single('content_home_tip',
                'You write one practical tip for a South African parent to help their child at home with a school topic: something they can do in 5 minutes with everyday things (kitchen, shop, taxi, sport). At most 2 sentences, warm, no jargon, no screens. Use {name} for the child. '
                .($language === 'zu' ? 'Write in isiZulu. ' : '').'Reply with JSON: {"tip": "..."}.',
                "Topic: {$title}\nLesson:\n".mb_substr($lesson, 0, 4000), true, 300))->json();
        } catch (AiException) {
            return;
        }
        $tip = trim((string) ($r['tip'] ?? ''));
        if ($tip === '' || mb_strlen($tip) > 400 || ! $this->moderation->check($tip)['pass']) {
            return;
        }
        DB::table('home_tips')->updateOrInsert(['topic_id' => $topicId, 'language' => $language], ['tip' => $tip, 'source' => 'ai', 'created_at' => now(), 'updated_at' => now()]);
    }
}
