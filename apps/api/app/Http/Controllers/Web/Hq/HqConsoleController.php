<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Access\Role;
use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\SubscriptionSource;
use App\Domain\Identity\OtpService;
use App\Domain\Learners\AgeWorld;
use App\Domain\Messaging\MessageStatus;
use App\Domain\Platform\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Models\AvatarItem;
use App\Models\IntegrationSetting;
use App\Models\LearnerProfile;
use App\Models\MessageLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\PhoneNumber;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/** HQ dashboard, family lookup (support), audit log and settings. */
final class HqConsoleController extends Controller
{
    public function dashboard(): Response
    {
        $today = now()->startOfDay();
        $learners = LearnerProfile::query()->get(['date_of_birth']);
        $byWorld = ['little' => 0, 'rising' => 0, 'future' => 0];
        foreach ($learners as $learner) {
            $byWorld[AgeWorld::forBirthDate($learner->date_of_birth)->value]++;
        }

        $messages = MessageLog::query()->where('created_at', '>=', now()->subDay());
        $total = (clone $messages)->count();
        $failed = (clone $messages)->where('status', MessageStatus::Failed->value)->count();

        return Inertia::render('hq/Dashboard', [
            'stats' => [
                'parents_today' => User::role(Role::Parent->value)->where('created_at', '>=', $today)->count(),
                'parents_total' => User::role(Role::Parent->value)->count(),
                'learners_total' => $learners->count(),
                'learners_by_world' => $byWorld,
                'messages_24h' => $total,
                'delivery_rate' => $total > 0 ? round(100 * ($total - $failed) / $total, 1) : null,
            ],
        ]);
    }

    /** Support lookup by phone or email. Every lookup is audited. */
    public function families(Request $request): Response
    {
        Gate::authorize('hq.families');
        $query = trim((string) $request->query('q', ''));
        $result = null;

        if ($query !== '') {
            $destination = OtpService::normaliseDestination($query);
            $parent = $destination !== null
                ? User::role(Role::Parent->value)->where(str_contains($destination, '@') ? 'email' : 'phone', $destination)->first()
                : null;

            activity('support')->causedBy($request->user())->performedOn($parent)
                ->withProperties(['query' => PhoneNumber::maskAny($destination ?? $query), 'found' => $parent !== null])
                ->event('family_lookup')->log('Support looked up a family');

            $result = $parent === null ? ['found' => false] : [
                'found' => true,
                'parent' => [
                    'name' => $parent->name,
                    'email' => $parent->email !== null ? PhoneNumber::maskEmail($parent->email) : null,
                    'phone' => $parent->phone !== null ? PhoneNumber::mask($parent->phone) : null,
                    'joined' => $parent->created_at?->toDateString(),
                    'last_login' => $parent->last_login_at?->toIso8601String(),
                    'status' => $parent->status,
                ],
                'learners' => $parent->learners()->withTrashed()->get()->map(fn (LearnerProfile $l): array => [
                    'uuid' => $l->uuid,
                    'plan' => $l->trashed() ? null : app(EntitlementService::class)->for($l),
                    'grants' => Subscription::query()->where('learner_profile_id', $l->id)->where('source', SubscriptionSource::HqGrant->value)->current()->get()
                        ->filter(fn (Subscription $s): bool => $s->givesAccess())
                        ->map(fn (Subscription $s): array => ['id' => $s->id, 'plan' => $s->plan->name, 'until' => $s->current_period_end?->toDateString(), 'reason' => $s->grant_reason])->values()->all(),
                    'first_name' => $l->first_name,
                    'age' => $l->age(),
                    'world' => $l->world()->worldName(),
                    'has_own_login' => $l->user_id !== null,
                    'closed' => $l->trashed(),
                ])->all(),
            ];
        }

        return Inertia::render('hq/Families', ['q' => $query, 'result' => $result, 'paidPlans' => Plan::query()->where('is_free', false)->where('active', true)->orderBy('sort')->get(['key', 'name']),
            'awardItems' => AvatarItem::query()->where('active', true)->where('unlock_rule', '!=', 'starter')->orderBy('sort')->get(['key', 'name']),
        ]);
    }

    public function audit(Request $request): Response
    {
        Gate::authorize('hq.audit');
        /** @var User $user */
        $user = $request->user();
        $filters = $request->validate([
            'area' => ['nullable', 'string', 'max:32'],
            'event' => ['nullable', 'string', 'max:40'],
            'user' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = Activity::query()->with('causer')->latest('id');
        // Support staff see only their own actions.
        if (! $user->hasRole(Role::HqAdmin->value)) {
            $query->where('causer_type', $user->getMorphClass())->where('causer_id', $user->id);
        }
        if (! empty($filters['area'])) {
            $query->where('log_name', $filters['area']);
        }
        if (! empty($filters['event'])) {
            $query->where('event', $filters['event']);
        }
        if (! empty($filters['user'])) {
            $ids = User::query()->where('name', 'ilike', '%'.$filters['user'].'%')->orWhere('email', 'ilike', '%'.$filters['user'].'%')->pluck('id');
            $query->where('causer_type', $user->getMorphClass())->whereIn('causer_id', $ids);
        }
        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('created_at', '<', now()->parse($filters['to'])->addDay());
        }

        $page = $query->paginate(50)->withQueryString()->through(fn (Activity $a): array => [
            'id' => $a->id,
            'when' => $a->created_at?->toIso8601String(),
            'area' => $a->log_name,
            'event' => $a->event,
            'description' => $a->description,
            'by' => $a->causer instanceof User ? $a->causer->name : 'System',
            'properties' => collect($a->properties?->toArray() ?? [])->except(['user_agent_hash'])->all(),
        ]);

        return Inertia::render('hq/Audit', [
            'entries' => $page,
            'filters' => $filters,
            'areas' => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name'),
        ]);
    }

    public function settings(PlatformSettings $settings): Response
    {
        Gate::authorize('hq.settings');

        return Inertia::render('hq/Settings', [
            'settings' => collect(PlatformSettings::DEFINITIONS)->map(fn (array $d, string $key): array => $d + ['key' => $key, 'value' => $settings->int($key)])->values(),
            'business' => collect(PlatformSettings::TEXT)->map(fn (array $d, string $key): array => $d + ['key' => $key, 'value' => $settings->text($key)])->values(),
            'badges' => DB::table('badges')->orderBy('sort')->get(['key', 'name', 'description', 'icon', 'active']),
            'voices' => collect(CurriculumSeeder::LANGUAGES)->except('sasl')->map(fn (string $name, string $code): array => [
                'language' => $code, 'name' => $name,
                'source' => DB::table('speech_voices')->where('language', $code)->value('source') ?? 'device',
                'voice' => DB::table('speech_voices')->where('language', $code)->value('voice'),
            ])->values(),
            'speechProviders' => ['azure' => IntegrationSetting::query()->where('provider', 'azure_speech')->where('enabled', true)->exists(), 'google' => IntegrationSetting::query()->where('provider', 'google_speech')->where('enabled', true)->exists()],
        ]);
    }

    /** Badge names and wording (Sprint 4D; Lumora signs off the final wording). */
    public function updateBadges(Request $request): RedirectResponse
    {
        Gate::authorize('hq.settings');
        $data = $request->validate([
            'badges' => ['required', 'array'],
            'badges.*.key' => ['required', 'exists:badges,key'],
            'badges.*.name' => ['required', 'string', 'max:60'],
            'badges.*.description' => ['required', 'string', 'max:200'],
            'badges.*.icon' => ['required', 'string', 'max:8'],
            'badges.*.active' => ['boolean'],
        ]);
        foreach ($data['badges'] as $b) {
            DB::table('badges')->where('key', $b['key'])->update(['name' => $b['name'], 'description' => $b['description'], 'icon' => $b['icon'], 'active' => (bool) ($b['active'] ?? true), 'updated_at' => now()]);
        }
        activity('settings')->causedBy($request->user())->event('badges_updated')->log('Badges updated');

        return back()->with('status', 'Badges saved.');
    }

    /** Read-aloud voice per language (S4-4): the device's voice, or Azure / Google. */
    public function updateVoices(Request $request): RedirectResponse
    {
        Gate::authorize('hq.settings');
        $data = $request->validate([
            'voices' => ['required', 'array'],
            'voices.*.language' => ['required', Rule::in(array_keys(CurriculumSeeder::LANGUAGES))],
            'voices.*.source' => ['required', Rule::in(['device', 'azure', 'google'])],
            'voices.*.voice' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9\-]+$/'],
        ]);
        foreach ($data['voices'] as $v) {
            DB::table('speech_voices')->updateOrInsert(['language' => $v['language']], ['source' => $v['source'], 'voice' => $v['voice'] ?: null, 'updated_at' => now(), 'created_at' => now()]);
        }
        activity('settings')->causedBy($request->user())->event('voices_updated')->log('Read-aloud voices updated');

        return back()->with('status', 'Voices saved. Server voices are made once per piece of text and cached.');
    }

    public function updateSettings(Request $request, PlatformSettings $settings): RedirectResponse
    {
        Gate::authorize('hq.settings');
        $rules = [];
        foreach (PlatformSettings::DEFINITIONS as $key => $d) {
            $rules[$key] = ['required', 'integer', "min:{$d['min']}", "max:{$d['max']}"];
        }
        foreach (PlatformSettings::TEXT as $key => $d) {
            $rules[$key] = ['nullable', 'string', "max:{$d['max']}"];
        }
        $rules['vat_number'][] = 'regex:/^4\d{9}$/';
        $rules['support_email'][] = 'email';
        $data = $request->validate($rules);
        /** @var User $user */
        $user = $request->user();

        foreach (PlatformSettings::TEXT as $key => $d) {
            $value = trim((string) ($data[$key] ?? ''));
            unset($data[$key]);
            if ($settings->text($key) !== $value) {
                $settings->setText($key, $value, $user);
            }
        }

        foreach ($data as $key => $value) {
            if ($settings->int($key) !== (int) $value) {
                $settings->set($key, (int) $value, $user);
            }
        }

        return back()->with('status', 'Settings saved.');
    }
}
