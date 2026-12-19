<?php

declare(strict_types=1);

namespace App\Domain\Strengths;

use App\Domain\Notifications\Notifier;
use App\Models\LearnerProfile;
use App\Models\SparkCard;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Spark Cards (Sprint 7D, spec §4.4): three short questions a week to the
 * parent of a child aged 1–7 ("This week, did Zinhle build with blocks?").
 * "Yes" becomes Strength Map interest evidence (weight: Spark Card, 40% by
 * default); "Not this week" and "Not sure" add nothing. The same three cards
 * stay all week; a card isn't asked again within 4 weeks; areas with the
 * least evidence come first.
 */
final class SparkCards
{
    public const PER_WEEK = 3;

    public const ZONE = 'Africa/Johannesburg';

    public function __construct(private readonly StrengthMap $map) {}

    public function eligible(LearnerProfile $learner): bool
    {
        return $learner->age() <= 7;
    }

    public static function week(?Carbon $at = null): string
    {
        return ($at ?? now())->copy()->setTimezone(self::ZONE)->startOfWeek()->toDateString();
    }

    /**
     * This week's cards (created on first look so they stay the same).
     *
     * @return list<array{uuid: string, icon: string, question: string, answer: string|null}>
     */
    public function thisWeek(LearnerProfile $learner, string $language): array
    {
        if (! $this->eligible($learner)) {
            return [];
        }
        $week = self::week();
        $rows = DB::table('spark_answers')->where('learner_profile_id', $learner->id)->where('week', $week)->orderBy('id')->get();
        if ($rows->count() < self::PER_WEEK) {
            foreach ($this->pick($learner, self::PER_WEEK - $rows->count(), $rows->pluck('spark_card_id')->all()) as $card) {
                DB::table('spark_answers')->insertOrIgnore(['uuid' => (string) Str::uuid(), 'learner_profile_id' => $learner->id, 'spark_card_id' => $card->id, 'week' => $week, 'created_at' => now(), 'updated_at' => now()]);
            }
            $rows = DB::table('spark_answers')->where('learner_profile_id', $learner->id)->where('week', $week)->orderBy('id')->get();
        }
        $cards = SparkCard::query()->whereIn('id', $rows->pluck('spark_card_id'))->get()->keyBy('id');
        $name = $learner->first_name;
        $out = [];
        foreach ($rows as $row) {
            $card = $cards->get($row->spark_card_id);
            if ($card instanceof SparkCard) {
                $out[] = ['uuid' => (string) $row->uuid, 'icon' => $card->icon, 'question' => $card->question($name, $language), 'answer' => $row->answer === null ? null : (string) $row->answer];
            }
        }

        return $out;
    }

    /** Record a parent's answer; "yes" becomes evidence, changing it later replaces it. */
    public function answer(LearnerProfile $learner, string $answerUuid, string $answer, ?User $by, string $channel): bool
    {
        $row = DB::table('spark_answers')->where('uuid', $answerUuid)->where('learner_profile_id', $learner->id)->first();
        if ($row === null || ! in_array($answer, ['yes', 'no', 'not_sure'], true)) {
            return false;
        }
        DB::table('spark_answers')->where('id', $row->id)->update(['answer' => $answer, 'answered_by' => $by?->id, 'channel' => $channel, 'answered_at' => now(), 'updated_at' => now()]);
        $card = SparkCard::query()->find($row->spark_card_id);
        if (! $card instanceof SparkCard) {
            return false;
        }
        $ref = "card:{$card->id}#".$row->week;
        if ($answer === 'yes') {
            $lang = $learner->home_language === 'zu' ? 'zu' : 'en';
            $this->map->record($learner, $card->area, 'interest', 0.8, 'spark_card', $ref, ($lang === 'zu' ? 'Okubonwe ekhaya: ' : 'Spotted at home: ').mb_strtolower((string) ($card->noticed[$lang] ?? $card->noticed['en'])));
        } else {
            DB::table('strength_evidence')->where('learner_profile_id', $learner->id)->where('source', 'spark_card')->where('source_ref', $ref)->delete();
        }

        return true;
    }

    /**
     * "Sparks we've noticed": the last 12 weeks of "yes", most often first.
     *
     * @return list<array{icon: string, text: string, area: string, times: int}>
     */
    public function noticed(LearnerProfile $learner, string $language): array
    {
        $since = now()->subWeeks(12)->toDateString();
        $counts = DB::table('spark_answers')->where('learner_profile_id', $learner->id)->where('answer', 'yes')->where('week', '>=', $since)
            ->groupBy('spark_card_id')->selectRaw('spark_card_id, count(*) as n')->orderByDesc('n')->pluck('n', 'spark_card_id');
        $out = [];
        foreach (SparkCard::query()->whereIn('id', $counts->keys())->get() as $card) {
            $out[] = ['icon' => $card->icon, 'text' => (string) ($card->noticed[$language] ?? $card->noticed['en']), 'area' => $card->area, 'times' => (int) $counts[$card->id]];
        }
        usort($out, fn (array $a, array $b): int => $b['times'] <=> $a['times']);

        return $out;
    }

    /**
     * Sunday: one waiting card goes to the parent with quick-reply buttons
     * (WhatsApp) or a link (push, in Lumora). Returns whether one was sent.
     */
    public function sendQuestion(LearnerProfile $learner, User $parent): bool
    {
        $language = $parent->locale === 'zu' ? 'zu' : 'en';
        $waiting = collect($this->thisWeek($learner, $language))->firstWhere('answer', null);
        if ($waiting === null) {
            return false;
        }
        $zu = collect($this->thisWeek($learner, 'zu'))->firstWhere('uuid', $waiting['uuid']);
        app(Notifier::class)->send($parent, 'spark_question', [
            'title' => "{$learner->first_name}: a quick question",
            'body' => $waiting['question'],
            'url' => "/parent/children/{$learner->uuid}?tab=learning#sparks",
            'params' => [$learner->first_name, $waiting['question']],
            'params_zu' => [$learner->first_name, $zu['question'] ?? $waiting['question']],
            'buttons' => ["spark:{$waiting['uuid']}:yes", "spark:{$waiting['uuid']}:no"],
        ]);

        return true;
    }

    /** A WhatsApp quick-reply tap: only the child's own parent's number counts. */
    public function fromWhatsApp(string $fromPhone, string $payload): bool
    {
        if (preg_match('/^spark:([0-9a-f-]{36}):(yes|no)$/', $payload, $m) !== 1) {
            return false;
        }
        $row = DB::table('spark_answers')->where('uuid', $m[1])->first();
        $learner = $row === null ? null : LearnerProfile::query()->find($row->learner_profile_id);
        $parent = $learner === null ? null : User::query()->find($learner->guardian_user_id);
        if ($learner === null || $parent === null || $parent->phone === null || ltrim($parent->phone, '+') !== ltrim($fromPhone, '+')) {
            return false;
        }

        return $this->answer($learner, $m[1], $m[2], $parent, 'whatsapp');
    }

    /**
     * @param  list<int>  $exclude
     * @return list<SparkCard>
     */
    private function pick(LearnerProfile $learner, int $count, array $exclude): array
    {
        $age = $learner->age();
        $recent = DB::table('spark_answers')->where('learner_profile_id', $learner->id)->where('week', '>=', now()->subWeeks(4)->toDateString())->pluck('spark_card_id')->all();
        $areaCounts = DB::table('strength_evidence')->join('strength_areas', 'strength_areas.id', '=', 'strength_evidence.strength_area_id')
            ->where('strength_evidence.learner_profile_id', $learner->id)->groupBy('strength_areas.key')->selectRaw('strength_areas.key, count(*) as n')->pluck('n', 'key');
        $cards = SparkCard::query()->where('status', 'published')->where('min_age', '<=', max(1, $age))->where('max_age', '>=', max(1, $age))
            ->whereNotIn('id', array_merge($exclude, $recent))->orderBy('id')->get();
        if ($cards->count() < $count) {
            $cards = SparkCard::query()->where('status', 'published')->whereNotIn('id', $exclude)->orderBy('id')->get();
        }
        // Least-evidenced areas first, one card per area, then rotate by week so families see variety.
        $offset = (int) now(self::ZONE)->format('W');
        $sorted = $cards->sortBy(fn (SparkCard $c): string => sprintf('%05d-%05d', (int) ($areaCounts[$c->area] ?? 0), ($c->id + $offset * 7) % 97))->values();
        $picked = [];
        $areas = [];
        foreach ($sorted as $card) {
            if (count($picked) < $count && ! in_array($card->area, $areas, true)) {
                $picked[] = $card;
                $areas[] = $card->area;
            }
        }

        return $picked;
    }
}
