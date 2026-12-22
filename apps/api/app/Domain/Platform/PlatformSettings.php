<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Settings HQ edits in HQ → Settings. Every setting is declared here with its
 * default, bounds and label, so the HQ page is generated from this list.
 */
final class PlatformSettings
{
    /** @var array<string, array{label: string, help: string, default: int, min: int, max: int}> */
    public const DEFINITIONS = [
        'max_learners_per_guardian' => ['label' => 'Learners per parent', 'help' => 'Most children one parent account can add.', 'default' => 8, 'min' => 1, 'max' => 20],
        'reconsent_grace_days' => ['label' => 'Re-consent grace period (days)', 'help' => 'After a new privacy policy is published, optional consents under the old version stay valid this long.', 'default' => 90, 'min' => 0, 'max' => 365],
        'parent_session_idle_minutes' => ['label' => 'Parent portal idle timeout (minutes)', 'help' => 'Parents are signed out of the web portal after this long without activity.', 'default' => 120, 'min' => 15, 'max' => 720],
        'price_change_notice_days' => ['label' => 'Price change notice (days)', 'help' => 'Existing subscribers keep their price this long after HQ changes it, and are told in advance.', 'default' => 30, 'min' => 0, 'max' => 90],
        'payment_grace_days' => ['label' => 'Failed payment grace (days)', 'help' => 'After a renewal fails, the learner keeps their plan this long while we remind the parent.', 'default' => 7, 'min' => 0, 'max' => 30],
        'refund_window_days' => ['label' => 'Self-service refund window (days)', 'help' => 'Parents can refund their first payment themselves within this many days.', 'default' => 7, 'min' => 0, 'max' => 30],
        'staff_session_idle_minutes' => ['label' => 'HQ idle timeout (minutes)', 'help' => 'HQ staff are signed out after this long without activity.', 'default' => 30, 'min' => 5, 'max' => 120],
        'weekly_summary_hour' => ['label' => 'Weekly summary hour (Sunday, SAST)', 'help' => 'When parents get the weekly summary for each child, 0–23. Default 18.', 'default' => 18, 'min' => 0, 'max' => 23],
        'ai_monthly_budget_usd' => ['label' => 'AI monthly budget (US$)', 'help' => 'HQ admins are e-mailed at 80% and 100%. At 100%, bulk content generation pauses and Lum AI moves to its fallback (cheaper) model; it is never switched off.', 'default' => 300, 'min' => 0, 'max' => 100000],
        'content_items_per_topic' => ['label' => 'Questions per topic', 'help' => 'The content engine keeps at least this many published questions per topic and language, spread over five difficulty levels.', 'default' => 40, 'min' => 10, 'max' => 200],
        // Sprint 4D: mastery rules (§5.3), editable so they can be tuned if they feel unfair.
        'mastery_confident_percent' => ['label' => 'Mastery: “confident” from practice (%)', 'help' => 'Share right in the last 10 practice questions, answered on at least 2 days.', 'default' => 80, 'min' => 50, 'max' => 100],
        'mastery_check_percent' => ['label' => 'Mastery: “confident” from a topic check (%)', 'help' => 'Topic check score that makes a topic “confident”.', 'default' => 70, 'min' => 50, 'max' => 100],
        'mastery_test_percent' => ['label' => 'Mastery: “mastered” from a topic test (%)', 'help' => 'Topic test score that makes a topic “mastered”.', 'default' => 85, 'min' => 50, 'max' => 100],
        'mastery_spaced_days' => ['label' => 'Mastery: spaced check after (days)', 'help' => 'A “confident” topic becomes “mastered” after a check at least this many days later scores the practice mark or more.', 'default' => 7, 'min' => 1, 'max' => 60],
        'mastery_review_weeks' => ['label' => 'Mastery: quick review after (weeks)', 'help' => 'A mastered topic not practised for this long asks for a quick review. It only steps back if the review is below the check mark.', 'default' => 8, 'min' => 2, 'max' => 52],
        'content_review_threshold' => ['label' => 'AI review pass mark (out of 5)', 'help' => 'Every check in the second-model review must score at least this to publish.', 'default' => 4, 'min' => 3, 'max' => 5],
        // Sprint 7A: Strength Map evidence weights (%) and how fast old evidence fades.
        'strength_weight_activity' => ['label' => 'Strength Map: weight of a discovery activity (%)', 'help' => 'How much one discovery answer counts. Default 100.', 'default' => 100, 'min' => 0, 'max' => 200],
        'strength_weight_mastery' => ['label' => 'Strength Map: weight of mastery (%)', 'help' => 'How much a topic reaching confident or mastered counts for its subject’s areas. Default 60.', 'default' => 60, 'min' => 0, 'max' => 200],
        'strength_weight_spark' => ['label' => 'Strength Map: weight of a parent’s Spark Card (%)', 'help' => 'How much a parent’s answer counts for ages 1–7. Default 40.', 'default' => 40, 'min' => 0, 'max' => 200],
        'break_minutes_little' => ['label' => 'Gentle break: minutes before a break, ages 1–7', 'help' => 'Lumi suggests a short movement or breathing break after this much learning. Parents can change it per child. Default 15.', 'default' => 15, 'min' => 5, 'max' => 120],
        'break_minutes_rising' => ['label' => 'Gentle break: minutes before a break, ages 8–13', 'help' => 'Default 25.', 'default' => 25, 'min' => 5, 'max' => 120],
        'break_minutes_future' => ['label' => 'Gentle break: minutes before a break, ages 14–18', 'help' => 'Default 40.', 'default' => 40, 'min' => 5, 'max' => 120],
        'strength_weight_game' => ['label' => 'Strength Map: weight of an early learning game round (%)', 'help' => 'How much one round of a game for ages 1–7 counts. Default 30.', 'default' => 30, 'min' => 0, 'max' => 200],
        'strength_weight_challenge' => ['label' => 'Strength Map: weight of a passed Workbench challenge (%)', 'help' => 'How much passing a build challenge counts for its skill’s areas. Default 100.', 'default' => 100, 'min' => 0, 'max' => 200],
        'strength_half_life_months' => ['label' => 'Strength Map: half-life (months)', 'help' => 'Evidence counts half as much after this long, so the map follows the child as they grow. Default 12.', 'default' => 12, 'min' => 3, 'max' => 60],
        // Sprint 8B: how often every career record is fact-checked again.
        // Sprint 8D: AI Career Video Studio.
        'career_video_monthly_cap' => ['label' => 'Career videos: most made per month', 'help' => 'New AI presenter videos per calendar month. 0 stops new videos; career pages then use read-aloud. Default 20.', 'default' => 20, 'min' => 0, 'max' => 500],
        'career_video_cost_cents' => ['label' => 'Career videos: cost per video (US cents)', 'help' => 'Counted in the AI budget for each video made. Default 200 ($2).', 'default' => 200, 'min' => 0, 'max' => 5000],
        // Sprint 16B: teacher price range (rand per hour).
        'teacher_rate_min' => ['label' => 'Teachers: lowest hourly rate (R)', 'help' => 'Teachers set their own rate inside this range. Default R150.', 'default' => 150, 'min' => 50, 'max' => 2000],
        'teacher_rate_max' => ['label' => 'Teachers: highest hourly rate (R)', 'help' => 'Default R600.', 'default' => 600, 'min' => 100, 'max' => 5000],
        // Sprint 17: Lumora's share of each lesson.
        'teacher_commission_percent' => ['label' => 'Teachers: Lumora commission (%)', 'help' => 'Taken from each lesson when it is released to the teacher. Default 20%.', 'default' => 20, 'min' => 0, 'max' => 60],
        // Sprint 18A: Help Now, a 15-minute session with an on-duty teacher.
        'help_now_price' => ['label' => 'Help Now: price per 15-minute session (R)', 'help' => 'Held from the family lesson wallet when a teacher accepts. Default R60.', 'default' => 60, 'min' => 10, 'max' => 500],
        // Sprint 21A: minimum ages for placements with partner organisations.
        'shadowing_min_age' => ['label' => 'Job shadowing: youngest age', 'help' => 'Listings can ask for older learners, not younger. Default 14.', 'default' => 14, 'min' => 13, 'max' => 18],
        'internship_min_age' => ['label' => 'Internships: youngest age', 'help' => 'Default 15.', 'default' => 15, 'min' => 14, 'max' => 18],
        'careers_recheck_months' => ['label' => 'Careers: re-check every (months)', 'help' => 'Each career is written and fact-checked again after this long. Default 12.', 'default' => 12, 'min' => 3, 'max' => 36],
    ];

    /**
     * Text settings: business details printed on receipts.
     *
     * @var array<string, array{label: string, help: string, max: int}>
     */
    public const TEXT = [
        'business_name' => ['label' => 'Business name on receipts', 'help' => 'Registered name of the company that sells Lumora.', 'max' => 120],
        'business_address' => ['label' => 'Business address', 'help' => 'Shown on every receipt.', 'max' => 240],
        'vat_number' => ['label' => 'VAT number', 'help' => 'Leave empty if not VAT-registered. When set, receipts become tax invoices showing 15% VAT.', 'max' => 20],
        'support_email' => ['label' => 'Support email on receipts', 'help' => 'Where parents ask about payments and refunds.', 'max' => 191],
    ];

    private const CACHE_KEY = 'platform_settings';

    public function int(string $key): int
    {
        $definition = self::DEFINITIONS[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}].");
        $stored = $this->all()[$key] ?? null;

        return is_int($stored) ? $stored : $definition['default'];
    }

    public function set(string $key, int $value, ?User $by = null): void
    {
        $definition = self::DEFINITIONS[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}].");
        if ($value < $definition['min'] || $value > $definition['max']) {
            throw new InvalidArgumentException("{$definition['label']} must be between {$definition['min']} and {$definition['max']}.");
        }

        $old = $this->int($key);
        DB::table('platform_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_by' => $by?->id, 'updated_at' => now(), 'created_at' => now()],
        );
        Cache::forget(self::CACHE_KEY);

        activity('settings')->causedBy($by)->withProperties(['key' => $key, 'old' => $old, 'new' => $value])
            ->event('updated')->log("Setting changed: {$definition['label']}");
    }

    public function text(string $key): string
    {
        if (! isset(self::TEXT[$key])) {
            throw new InvalidArgumentException("Unknown setting [{$key}].");
        }
        $stored = $this->all()[$key] ?? null;

        return is_string($stored) ? $stored : '';
    }

    public function setText(string $key, string $value, ?User $by = null): void
    {
        $definition = self::TEXT[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}].");
        $value = trim(mb_substr($value, 0, $definition['max']));
        $old = $this->text($key);

        DB::table('platform_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_by' => $by?->id, 'updated_at' => now(), 'created_at' => now()],
        );
        Cache::forget(self::CACHE_KEY);

        activity('settings')->causedBy($by)->withProperties(['key' => $key, 'old' => $old, 'new' => $value])
            ->event('updated')->log("Setting changed: {$definition['label']}");
    }

    /** VAT-registered when a VAT number is set. */
    public function vatRegistered(): bool
    {
        return $this->text('vat_number') !== '';
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        /** @var array<string, mixed> */
        return Cache::remember(self::CACHE_KEY, 300, fn (): array => DB::table('platform_settings')
            ->pluck('value', 'key')
            ->map(fn ($value): mixed => json_decode((string) $value, true))
            ->all());
    }
}
