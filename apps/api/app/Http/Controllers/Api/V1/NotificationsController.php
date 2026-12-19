<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Notifications\Notifier;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Notification settings, devices and in-app messages (Sprint 6C).
 * Parents manage their own types and quiet hours, and their children's.
 */
final class NotificationsController extends Controller
{
    public function __construct(private readonly Notifier $notifier) {}

    /** Types for me (parent) or for a child, with channels on/off, plus quiet hours. */
    public function preferences(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $learner = $this->learner($request);

        return response()->json(['data' => [
            'types' => $this->types($learner ?? $user, $learner !== null ? 'learner' : 'parent'),
            'quiet_start' => $user->quiet_start,
            'quiet_end' => $user->quiet_end,
        ]]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $learner = $this->learner($request);
        $data = $request->validate([
            'preferences' => ['array'],
            'preferences.*.type' => ['required', 'string', 'exists:notification_types,key'],
            'preferences.*.channel' => ['required', Rule::in(Notifier::CHANNELS)],
            'preferences.*.enabled' => ['required', 'boolean'],
            'quiet_start' => ['nullable', 'date_format:H:i'],
            'quiet_end' => ['nullable', 'date_format:H:i'],
        ]);
        foreach ($data['preferences'] ?? [] as $p) {
            $type = DB::table('notification_types')->where('key', $p['type'])->first();
            $allowed = (array) json_decode((string) $type?->channels, true);
            if ($type === null || ! $type->can_opt_out || ! in_array($p['channel'], $allowed, true) || $type->audience !== ($learner !== null ? 'learner' : 'parent')) {
                continue; // safety alerts and the like can't be switched off
            }
            DB::table('notification_preferences')->updateOrInsert(
                ['user_id' => $learner === null ? $user->id : null, 'learner_profile_id' => $learner?->id, 'type' => $p['type'], 'channel' => $p['channel']],
                ['enabled' => $p['enabled'], 'created_at' => now(), 'updated_at' => now()],
            );
        }
        if ($learner === null && isset($data['quiet_start'], $data['quiet_end'])) {
            $user->update(['quiet_start' => $data['quiet_start'], 'quiet_end' => $data['quiet_end']]);
        }

        return $this->preferences($request);
    }

    /** Registers this device for push: an Expo token (apps) or a Web Push subscription (website). */
    public function registerDevice(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'platform' => ['required', 'in:ios,android,web'],
            'token' => ['required', 'string', 'max:1000'],
            'keys' => ['required_if:platform,web', 'array'],
            'keys.p256dh' => ['required_if:platform,web', 'string', 'max:200'],
            'keys.auth' => ['required_if:platform,web', 'string', 'max:100'],
            'learner' => ['nullable', 'uuid'],
        ]);
        if ($data['platform'] !== 'web' && ! preg_match('/^Expo(nent)?PushToken\[.+\]$/', $data['token'])) {
            abort(422, 'Not an Expo push token.');
        }
        if ($data['platform'] === 'web' && ! str_starts_with($data['token'], 'https://')) {
            abort(422, 'Not a push endpoint.');
        }
        $learner = isset($data['learner']) ? LearnerProfile::query()->where('uuid', $data['learner'])->first() : null;
        if ($learner !== null) {
            Gate::authorize('personalise', $learner);
        }
        DB::table('push_tokens')->updateOrInsert(['token_hash' => hash('sha256', $data['token'])], [
            'user_id' => $user->id, 'learner_profile_id' => $learner?->id, 'platform' => $data['platform'], 'token' => $data['token'],
            'keys' => isset($data['keys']) ? json_encode($data['keys']) : null, 'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['data' => ['registered' => true]], 201);
    }

    public function forgetDevice(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:1000']]);
        DB::table('push_tokens')->where('token_hash', hash('sha256', $data['token']))->where('user_id', $this->user($request)->id)->delete();

        return response()->json(['data' => ['removed' => true]]);
    }

    /** In-app messages for me (parent) or a child. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $learner = $this->learner($request);
        $rows = DB::table('notifications')->where('channel', 'in_app')
            ->where($learner !== null ? 'learner_profile_id' : 'user_id', $learner->id ?? $user->id)
            ->latest('id')->limit(50)->get(['uuid', 'type', 'title', 'body', 'data', 'read_at', 'created_at']);

        return response()->json(['data' => [
            'unread' => $rows->whereNull('read_at')->count(),
            'items' => $rows->map(fn (object $n): array => ['uuid' => $n->uuid, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body,
                'url' => json_decode((string) $n->data, true)['url'] ?? null, 'read' => $n->read_at !== null, 'created_at' => (string) $n->created_at]),
        ]]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $learner = $this->learner($request);
        DB::table('notifications')->where('channel', 'in_app')->whereNull('read_at')
            ->where($learner !== null ? 'learner_profile_id' : 'user_id', $learner->id ?? $user->id)->update(['read_at' => now()]);

        return response()->json(['data' => ['unread' => 0]]);
    }

    /** @return list<array<string, mixed>> */
    private function types(User|LearnerProfile $owner, string $audience): array
    {
        return DB::table('notification_types')->where('audience', $audience)->where('active', true)->orderBy('key')->get()
            ->map(function (object $t) use ($owner): array {
                $on = $this->notifier->channelsFor($owner, $t);

                return ['key' => $t->key, 'label' => $t->label, 'description' => $t->description, 'can_opt_out' => (bool) $t->can_opt_out,
                    'channels' => array_map(fn (string $c): array => ['channel' => $c, 'enabled' => in_array($c, $on, true)], (array) json_decode((string) $t->channels, true))];
            })->all();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** ?learner=uuid: a child's settings; only their parent may change them. */
    private function learner(Request $request): ?LearnerProfile
    {
        $uuid = $request->query('learner', $request->input('learner_settings'));
        if (! is_string($uuid) || $uuid === '') {
            return null;
        }
        $learner = LearnerProfile::query()->where('uuid', $uuid)->firstOrFail();
        Gate::authorize($request->isMethod('GET') ? 'view' : 'manage', $learner);

        return $learner;
    }
}
