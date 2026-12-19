<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Discovery\DiscoveryBody;
use App\Domain\Discovery\DiscoveryGenerator;
use App\Domain\Discovery\DiscoveryImages;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateDiscoveryActivity;
use App\Jobs\IllustrateDiscoveryActivity;
use App\Models\DiscoveryActivity;
use App\Models\DiscoveryImage;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Discovery (Sprint 7B, §4.2; S7-5). Activities are generated and
 * checked automatically; HQ can look, preview, edit, withdraw, roll back,
 * add its own or ask for more now. The image library sits alongside.
 */
final class HqDiscoveryController extends Controller
{
    public function __construct(private readonly DiscoveryBody $body) {}

    public function index(Request $request, DiscoveryGenerator $generator, DiscoveryImages $images): Response
    {
        Gate::authorize('hq.content');
        $world = in_array($request->query('world'), DiscoveryActivity::WORLDS, true) ? (string) $request->query('world') : 'rising';
        $selected = $request->query('activity');
        $activity = is_string($selected) ? DiscoveryActivity::query()->where('uuid', $selected)->first() : null;
        $plays = DB::table('discovery_attempts')->whereNotNull('finished_at')->groupBy('discovery_activity_id')->selectRaw('discovery_activity_id, count(*) as n')->pluck('n', 'discovery_activity_id');

        return Inertia::render('hq/Discovery', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'world' => $world,
            'areas' => DB::table('strength_areas')->orderBy('sort')->get(['key', 'icon', 'name'])->map(fn (object $a): array => ['key' => $a->key, 'icon' => $a->icon, 'name' => json_decode((string) $a->name, true)['en'] ?? $a->key])->values(),
            'counts' => DiscoveryActivity::query()->groupBy('world', 'status')->selectRaw('world, status, count(*) as n')->get()->groupBy('world')
                ->map(fn ($rows) => $rows->pluck('n', 'status'))->all(),
            'activities' => DiscoveryActivity::query()->where('world', $world)->orderByRaw("case status when 'published' then 0 when 'draft' then 1 when 'rejected' then 2 else 3 end")->orderByDesc('id')->limit(200)->get()
                ->map(fn (DiscoveryActivity $a): array => ['uuid' => $a->uuid, 'title' => $a->title['en'] ?? '', 'kind' => $a->kind, 'focus' => $a->focus, 'setting' => $a->setting, 'status' => $a->status, 'source' => $a->source, 'version' => $a->version, 'plays' => (int) ($plays[$a->id] ?? 0), 'checks' => $a->checks])->values(),
            'selected' => $activity === null ? null : [
                'uuid' => $activity->uuid, 'status' => $activity->status, 'source' => $activity->source, 'version' => $activity->version, 'checks' => $activity->checks,
                'body' => $this->body->of($activity),
                'versions' => DB::table('discovery_activity_versions')->leftJoin('users', 'users.id', '=', 'discovery_activity_versions.created_by')->where('discovery_activity_id', $activity->id)
                    ->orderByDesc('number')->limit(20)->get(['discovery_activity_versions.number', 'discovery_activity_versions.created_at', 'users.name'])->map(fn (object $v): array => ['number' => (int) $v->number, 'at' => (string) $v->created_at, 'by' => $v->name ?? 'Automatic'])->values(),
            ],
            'generator' => ['ai' => $generator->available(), 'images' => $images->available()],
            'images' => DiscoveryImage::query()->latest('id')->limit(60)->get()->map(fn (DiscoveryImage $i): array => ['uuid' => $i->uuid, 'url' => $i->path === '' ? null : $i->url(), 'tags' => $i->tags, 'status' => $i->status, 'checks' => $i->checks])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $activity = $this->body->save(null, (array) $request->input('body'), 'hq', $this->user($request), 'draft');
        $this->audit($request, 'created', $activity);

        return redirect("/hq/discovery?world={$activity->world}&activity={$activity->uuid}")->with('status', 'Saved as a draft.');
    }

    public function update(Request $request, DiscoveryActivity $activity): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $this->body->save($activity, (array) $request->input('body'), $activity->source, $this->user($request));
        $this->audit($request, 'edited', $activity);

        return back()->with('status', 'Saved.');
    }

    public function status(Request $request, DiscoveryActivity $activity): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $status = $request->validate(['status' => ['required', Rule::in(['published', 'withdrawn', 'draft'])]])['status'];
        $activity->update(['status' => $status, 'published_at' => $status === 'published' ? ($activity->published_at ?? now()) : $activity->published_at]);
        if ($status === 'published') {
            IllustrateDiscoveryActivity::dispatch($activity->id);
        }
        $this->audit($request, $status, $activity);

        return back()->with('status', $status === 'published' ? 'Published.' : ($status === 'withdrawn' ? 'Withdrawn: learners no longer see it.' : 'Moved to drafts.'));
    }

    public function rollback(Request $request, DiscoveryActivity $activity, int $number): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $body = DB::table('discovery_activity_versions')->where('discovery_activity_id', $activity->id)->where('number', $number)->value('body');
        abort_if($body === null, 404);
        $this->body->save($activity, (array) json_decode((string) $body, true), $activity->source, $this->user($request));
        $this->audit($request, "rolled_back_to_{$number}", $activity);

        return back()->with('status', "Back to version {$number} (saved as a new version).");
    }

    public function generate(Request $request, DiscoveryGenerator $generator): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['world' => ['required', Rule::in(DiscoveryActivity::WORLDS)], 'focus' => ['nullable', Rule::exists('strength_areas', 'key')]]);
        if (! $generator->available()) {
            return back()->with('error', 'Connect an AI provider in Integrations first.');
        }
        GenerateDiscoveryActivity::dispatch($data['world'], $data['focus'] ?? null);

        return back()->with('status', 'Writing and checking a new activity. It appears here in a minute or two.');
    }

    public function withdrawImage(Request $request, DiscoveryImage $image): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $image->update(['status' => 'withdrawn']);
        DB::table('discovery_items')->where('discovery_image_id', $image->id)->update(['discovery_image_id' => null]);
        DB::table('discovery_options')->where('discovery_image_id', $image->id)->update(['discovery_image_id' => null]);
        activity('discovery')->causedBy($this->user($request))->withProperties(['image' => $image->uuid])->event('image_withdrawn')->log('Discovery image withdrawn');

        return back()->with('status', 'Picture withdrawn; the activity falls back to its built-in illustration.');
    }

    private function audit(Request $request, string $event, DiscoveryActivity $activity): void
    {
        activity('discovery')->causedBy($this->user($request))->withProperties(['activity' => $activity->uuid, 'version' => $activity->version])->event($event)->log("Discovery activity {$event}");
    }

    private function user(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }
}
