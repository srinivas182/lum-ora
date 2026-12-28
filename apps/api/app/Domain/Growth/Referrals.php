<?php

declare(strict_types=1);

namespace App\Domain\Growth;

use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\SubscriptionSource;
use App\Domain\Billing\SubscriptionStatus;
use App\Domain\Notifications\Notifier;
use App\Models\Campaign;
use App\Models\LearnerProfile;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Referral;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Referral codes and campaigns (Sprint 24B, S24-5, S24-6, S24-8).
 *
 * Every parent has a code. A family that signs up with a referral or campaign
 * code is linked once. On the new family's first payment, rewards are given
 * as HQ-style plan grants (never touching billing); a refunded first payment
 * takes them back. Referrers only ever see counts.
 */
final class Referrals
{
    /** The default referral reward (S24-5): 30 days of Premium for one child, on each side. */
    public const REWARD_PLAN = 'premium';

    public const REWARD_DAYS = 30;

    /** A parent can earn at most this many referral rewards in 12 months. */
    public const YEARLY_CAP = 12;

    public const SOURCES = ['radio', 'school', 'whatsapp', 'sponsor', 'social', 'other'];

    public static function normalise(?string $code): ?string
    {
        $c = strtoupper(trim((string) $code));
        $c = (string) preg_replace('/[^A-Z0-9-]/', '', $c);

        return $c === '' ? null : mb_substr($c, 0, 24);
    }

    /** The parent's own code, made on first use from their first name: "NOMSA-7K2". */
    public function codeFor(User $user): string
    {
        $row = DB::table('referral_codes')->where('user_id', $user->id)->value('code');
        if (is_string($row)) {
            return $row;
        }
        $base = strtoupper(Str::limit((string) preg_replace('/[^A-Za-z]/', '', Str::ascii(Str::before(trim($user->name), ' '))), 10, '')) ?: 'LUMORA';
        do {
            $code = $base.'-'.strtoupper(Str::random(3));
            $code = (string) preg_replace('/[^A-Z0-9-]/', '7', $code);
        } while ($this->taken($code));
        DB::table('referral_codes')->insert(['user_id' => $user->id, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);

        return $code;
    }

    /** A parent may change their code once (S24-8). */
    public function changeCode(User $user, string $wanted): string
    {
        $this->codeFor($user);
        $code = self::normalise($wanted);
        if ($code === null || preg_match('/^[A-Z][A-Z0-9-]{3,19}$/', $code) !== 1) {
            throw ValidationException::withMessages(['code' => 'Use 4 to 20 letters, numbers or dashes, starting with a letter.']);
        }
        if ((bool) DB::table('referral_codes')->where('user_id', $user->id)->value('changed')) {
            throw ValidationException::withMessages(['code' => 'You have already changed your code once.']);
        }
        if ($this->taken($code)) {
            throw ValidationException::withMessages(['code' => 'That code is taken. Try another.']);
        }
        DB::table('referral_codes')->where('user_id', $user->id)->update(['code' => $code, 'changed' => true, 'updated_at' => now()]);

        return $code;
    }

    private function taken(string $code): bool
    {
        return DB::table('referral_codes')->where('code', $code)->exists() || Campaign::query()->where('code', $code)->exists();
    }

    /**
     * Links a new family to the code they signed up with. Unknown codes,
     * closed campaigns and codes used on an existing family are ignored.
     */
    public function attach(User $newParent, ?string $code): ?Referral
    {
        $code = self::normalise($code);
        if ($code === null || Referral::query()->where('referred_user_id', $newParent->id)->exists()) {
            return null;
        }
        $referrer = DB::table('referral_codes')->where('code', $code)->value('user_id');
        $campaign = $referrer === null ? Campaign::query()->where('code', $code)->first() : null;
        if ($referrer === null && ($campaign === null || ! $campaign->isOpen())) {
            return null;
        }
        $referral = Referral::query()->create(['referred_user_id' => $newParent->id, 'referrer_user_id' => $referrer, 'campaign_id' => $campaign?->id, 'code' => $code, 'status' => 'joined']);
        if ($referrer !== null && $this->sameFamily(User::query()->findOrFail((int) $referrer), $newParent)) {
            $referral->forceFill(['status' => 'void', 'void_reason' => 'same_person'])->save();
        }
        activity('growth')->performedOn($newParent)->withProperties(['code' => $code, 'campaign' => $campaign?->code, 'status' => $referral->status])->event('referral_joined')->log('Joined with a code');

        return $referral;
    }

    /** "Your own second email": the same phone, or the same mailbox once +tags (and Gmail dots) are ignored. */
    private function sameFamily(User $a, User $b): bool
    {
        if ($a->id === $b->id || ($a->phone !== null && $a->phone === $b->phone)) {
            return true;
        }
        $mailbox = function (?string $email): ?string {
            if ($email === null || ! str_contains($email, '@')) {
                return null;
            }
            [$local, $domain] = explode('@', mb_strtolower($email), 2);
            $local = Str::before($local, '+');
            if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
                [$local, $domain] = [str_replace('.', '', $local), 'gmail.com'];
            }

            return "{$local}@{$domain}";
        };

        return $mailbox($a->email) !== null && $mailbox($a->email) === $mailbox($b->email);
    }

    /** The new family's first payment: rewards for both sides (S24-5, S24-6). Called after the payment is recorded. */
    public function firstPayment(Payment $payment): void
    {
        $payer = $payment->subscription->payer;
        if ($payer === null) {
            return;
        }
        $referral = Referral::query()->where('referred_user_id', $payer->id)->where('status', 'joined')->first();
        if ($referral === null) {
            return;
        }
        DB::transaction(function () use ($referral, $payment, $payer): void {
            $grants = [];
            if ($referral->campaign_id !== null) {
                $campaign = Campaign::query()->find($referral->campaign_id);
                if ($campaign !== null && $campaign->reward_plan !== null && $campaign->reward_days > 0) {
                    $grants[] = $this->give($payer, $campaign->reward_plan, $campaign->reward_days, "Campaign {$campaign->code}");
                }
            } elseif ($referral->referrer_user_id !== null) {
                $referrer = User::query()->find($referral->referrer_user_id);
                $earned = Referral::query()->where('referrer_user_id', $referral->referrer_user_id)->where('status', 'rewarded')->where('converted_at', '>', now()->subYear())->count();
                $grants[] = $this->give($payer, self::REWARD_PLAN, self::REWARD_DAYS, 'Joined with a friend’s code');
                if ($referrer !== null && $earned < self::YEARLY_CAP) {
                    $grants[] = $this->give($referrer, self::REWARD_PLAN, self::REWARD_DAYS, 'A family joined with your code');
                    DB::afterCommit(fn () => app(Notifier::class)->send($referrer, 'referral', [
                        'title' => 'A family joined with your code', 'body' => 'Thank you for sharing Lumora! One of your children has a free month of Premium.', 'url' => '/parent/account',
                    ]));
                }
            }
            $referral->forceFill(['status' => 'rewarded', 'payment_id' => $payment->id, 'converted_at' => now(), 'grants' => array_values(array_filter($grants))])->save();
        });
        activity('growth')->performedOn($payer)->withProperties(['code' => $referral->code, 'grants' => $referral->grants])->event('referral_rewarded')->log('Referral rewarded on first payment');
    }

    /** A refunded first payment takes the rewards back (S24-5). */
    public function refunded(Payment $payment): void
    {
        $referral = Referral::query()->where('payment_id', $payment->id)->where('status', 'rewarded')->first();
        if ($referral === null) {
            return;
        }
        Subscription::query()->whereIn('id', $referral->grants ?? [])->where('source', SubscriptionSource::HqGrant->value)
            ->get()->each(fn (Subscription $s) => $s->forceFill(['status' => SubscriptionStatus::Expired, 'current_period_end' => now(), 'cancelled_at' => now()])->save());
        $referral->forceFill(['status' => 'void', 'void_reason' => 'refunded'])->save();
        activity('growth')->withProperties(['referral' => $referral->id])->event('referral_voided')->log('Referral rewards taken back after a refund');
    }

    /** One child of the family (the one with the smallest plan, then the oldest profile) gets the days. */
    private function give(User $parent, string $planKey, int $days, string $reason): ?int
    {
        $plan = Plan::query()->where('key', $planKey)->where('is_free', false)->first();
        $child = LearnerProfile::query()->where('guardian_user_id', $parent->id)->whereNull('deleted_at')->orderBy('id')->get()
            ->sortBy(fn (LearnerProfile $l): int => app(EntitlementService::class)->current($l)?->plan->sort ?? 0)->first();
        if ($plan === null || $child === null) {
            return null;
        }

        return Subscription::query()->create([
            'learner_profile_id' => $child->id, 'plan_id' => $plan->id, 'source' => SubscriptionSource::HqGrant, 'status' => SubscriptionStatus::Active, 'price_cents' => 0,
            'current_period_start' => now(), 'current_period_end' => now()->addDays($days), 'cancel_at_period_end' => true, 'grant_reason' => $reason,
        ])->id;
    }

    /**
     * What a parent sees: their code, link and counts only (S24-8).
     *
     * @return array{code: string, link: string, changed: bool, joined: int, rewarded: int, reward: string}
     */
    public function summary(User $user): array
    {
        $code = $this->codeFor($user);
        $q = Referral::query()->where('referrer_user_id', $user->id);

        return [
            'code' => $code, 'link' => url("/r/{$code}"), 'changed' => (bool) DB::table('referral_codes')->where('user_id', $user->id)->value('changed'),
            'joined' => (clone $q)->where('status', '!=', 'void')->count(), 'rewarded' => (clone $q)->where('status', 'rewarded')->count(),
            'reward' => 'When a family you invite makes its first payment, you each get a free month of Premium for one child.',
        ];
    }

    /**
     * Funnel for a set of referred families: sign-ups → child added → onboarded → active in week 1 → first payment.
     *
     * @param  list<int>  $userIds
     * @return array{signups: int, child: int, onboarded: int, active_week1: int, paid: int}
     */
    public static function funnel(array $userIds): array
    {
        if ($userIds === []) {
            return ['signups' => 0, 'child' => 0, 'onboarded' => 0, 'active_week1' => 0, 'paid' => 0];
        }
        $kids = DB::table('learner_profiles')->whereIn('guardian_user_id', $userIds);
        $active = DB::table('learning_days')->join('learner_profiles', 'learner_profiles.id', '=', 'learning_days.learner_profile_id')->whereIn('learner_profiles.guardian_user_id', $userIds)
            ->whereRaw("learning_days.date < (learner_profiles.created_at + interval '7 days')::date")->distinct()->count('learner_profiles.guardian_user_id');

        return [
            'signups' => count($userIds),
            'child' => (clone $kids)->distinct()->count('guardian_user_id'),
            'onboarded' => (clone $kids)->whereNotNull('onboarded_at')->distinct()->count('guardian_user_id'),
            'active_week1' => $active,
            'paid' => DB::table('subscriptions')->whereIn('payer_user_id', $userIds)->where('source', '!=', 'hq_grant')->whereIn('status', ['active', 'past_due', 'cancelled', 'expired'])
                ->whereExists(fn ($q) => $q->from('payments')->whereColumn('payments.subscription_id', 'subscriptions.id')->whereIn('payments.status', ['paid', 'partially_refunded']))->distinct()->count('payer_user_id'),
        ];
    }
}
