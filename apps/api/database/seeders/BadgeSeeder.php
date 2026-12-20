<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Badges (Sprint 4 learning badges and Sprint 10C Workbench badges), in
 * English and isiZulu, with the rule that earns each one and the avatar item
 * it unlocks. Wording is placeholder until Lumora signs it off (editable in
 * HQ → Badges); badges HQ has edited are never overwritten.
 */
class BadgeSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: array<string, mixed>, 7: ?string, 8: int}> */
    public const BADGES = [
        ['first_session', '👣', 'First steps', 'Izinyathelo zokuqala', 'Finished your first coaching session.', 'Uqede iseshini yakho yokuqala yokuqeqeshwa.', ['event' => 'session_done', 'count' => 1], null, 1],
        ['first_mastered', '🏅', 'Topic master', 'Ingcweti yesihloko', 'Mastered your first topic.', 'Wazi kahle isihloko sakho sokuqala.', ['event' => 'topic_mastered', 'count' => 1], 'star-jersey', 2],
        ['five_mastered', '🖐️', 'Five strong', 'Abahlanu abaqinile', 'Mastered five topics.', 'Wazi kahle izihloko ezinhlanu.', ['event' => 'topic_mastered', 'count' => 5], 'grad-cap', 3],
        ['term_complete', '🏆', 'Term champion', 'Umpetha wethemu', 'Mastered every topic of a subject for a term.', 'Wazi kahle zonke izihloko zesifundo sethemu.', ['event' => 'term_complete', 'count' => 1], null, 4],
        ['first_challenge', '🛠️', 'First build', 'Ukwakha kokuqala', 'Passed your first Workbench challenge.', 'Uphumelele inselelo yakho yokuqala ye-Workbench.', ['event' => 'challenge_passed', 'count' => 1], 'sunnies', 10],
        ['three_challenges', '🧰', 'Busy builder', 'Umakhi omatasa', 'Passed three Workbench challenges.', 'Uphumelele izinselelo ezintathu ze-Workbench.', ['event' => 'challenge_passed', 'count' => 3], 'trophy', 11],
        ['first_lab', '🔬', 'Lab explorer', 'Umhloli welebhu', 'Ran your first fair experiment.', 'Wenze isivivinyo sakho sokuqala esinobulungiswa.', ['event' => 'lab_passed', 'count' => 1], null, 12],
        ['first_make', '🎨', 'Maker', 'Umenzi', 'Shared your first Make & show.', 'Wabelane nge-Make & show yakho yokuqala.', ['event' => 'make_passed', 'count' => 1], 'paintbrush', 13],
        ['level_complete', '🪜', 'Level up', 'Izinga eliphezulu', 'Finished every challenge in a level.', 'Uqede zonke izinselelo ezingeni.', ['event' => 'level_complete', 'count' => 1], null, 14],
        ['skill_complete', '⭐', 'Skilled', 'Unekhono', 'Finished every challenge in a skill.', 'Uqede zonke izinselelo zekhono.', ['event' => 'skill_complete', 'count' => 1], null, 15],
        ['little_player', '🧸', 'Little player', 'Umdlali omncane', 'Played five early learning games.', 'Udlale imidlalo emihlanu yokufunda.', ['event' => 'games_played', 'count' => 5], null, 5],
        ['all_skills', '🌟', 'All-rounder', 'Owenza konke', 'Passed a challenge in all three launch skills.', 'Uphumelele inselelo kuwo onke amakhono amathathu.', ['event' => 'skills_tried', 'count' => 3], null, 16],
    ];

    public function run(): void
    {
        $now = now();
        foreach (self::BADGES as [$key, $icon, $en, $zu, $aboutEn, $aboutZu, $rule, $item, $sort]) {
            $existing = DB::table('badges')->where('key', $key)->first();
            if ($existing !== null && $existing->source === 'hq') {
                continue;
            }
            DB::table('badges')->updateOrInsert(['key' => $key], [
                'name' => $en, 'description' => $aboutEn, 'icon' => $icon, 'sort' => $sort, 'active' => true,
                'title' => json_encode(['en' => $en, 'zu' => $zu]), 'about' => json_encode(['en' => $aboutEn, 'zu' => $aboutZu]),
                'rule' => json_encode($rule), 'avatar_item_key' => $item, 'updated_at' => $now, 'created_at' => $existing->created_at ?? $now,
            ]);
        }
    }
}
