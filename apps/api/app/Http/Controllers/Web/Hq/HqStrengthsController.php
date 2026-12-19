<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Strengths\SparkCardGenerator;
use App\Http\Controllers\Controller;
use App\Models\SparkCard;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Strengths (Sprint 7A): the six areas' wording in English and isiZulu
 * (Lumora supplies the final wording, S7-1) and which subjects feed which
 * area when a topic is mastered. Evidence weights live in HQ → Settings.
 */
final class HqStrengthsController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('hq.content');
        $map = DB::table('subject_strength_areas')->get()->groupBy('subject_id');

        return Inertia::render('hq/Strengths', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'areas' => DB::table('strength_areas')->orderBy('sort')->get()->map(fn (object $a): array => [
                'id' => $a->id, 'key' => $a->key, 'icon' => $a->icon, 'colour' => $a->colour, 'active' => (bool) $a->active,
                'name' => json_decode((string) $a->name, true), 'description' => json_decode((string) $a->description, true), 'explore' => json_decode((string) $a->explore, true),
            ])->values(),
            'subjects' => Subject::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])->map(fn (Subject $s): array => [
                'id' => $s->id, 'code' => $s->code, 'name' => $s->name,
                'weights' => $map->get($s->id, collect())->mapWithKeys(fn (object $r): array => [(int) $r->strength_area_id => (float) $r->weight])->all(),
            ])->values(),
            // Sprint 7D: Spark Cards, written automatically; HQ can edit, withdraw or add.
            'sparkCards' => SparkCard::query()->orderBy('area')->orderByRaw("case status when 'published' then 0 when 'rejected' then 1 else 2 end")->orderBy('id')->get()
                ->map(fn (SparkCard $c): array => ['uuid' => $c->uuid, 'area' => $c->area, 'icon' => $c->icon, 'prompt' => $c->prompt, 'noticed' => $c->noticed, 'status' => $c->status, 'source' => $c->source, 'checks' => $c->checks,
                    'yes' => (int) DB::table('spark_answers')->where('spark_card_id', $c->id)->where('answer', 'yes')->count(), 'asked' => (int) DB::table('spark_answers')->where('spark_card_id', $c->id)->whereNotNull('answer')->count()])->values(),
            'ai' => app(SparkCardGenerator::class)->available(),
            'evidence' => [
                'learners' => DB::table('strength_evidence')->distinct()->count('learner_profile_id'),
                'pieces' => DB::table('strength_evidence')->count(),
            ],
        ]);
    }

    public function updateArea(Request $request, int $area): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $text = ['required', 'array:en,zu', 'size:2'];
        $data = $request->validate([
            'name' => $text, 'name.*' => ['required', 'string', 'max:40'],
            'description' => $text, 'description.*' => ['required', 'string', 'max:160'],
            'explore' => $text, 'explore.*' => ['required', 'string', 'max:200'],
            'icon' => ['required', 'string', 'max:16'],
            'colour' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'active' => ['required', 'boolean'],
        ]);
        $updated = DB::table('strength_areas')->where('id', $area)->update([
            'name' => json_encode($data['name']), 'description' => json_encode($data['description']), 'explore' => json_encode($data['explore']),
            'icon' => $data['icon'], 'colour' => $data['colour'], 'active' => $data['active'], 'updated_at' => now(),
        ]);
        abort_if($updated === 0, 404);
        activity('strengths')->causedBy($request->user())->withProperties(['area' => $area])->event('area_saved')->log('Strength area saved');

        return back()->with('status', 'Area saved.');
    }

    /** Create (no uuid) or edit a Spark Card. */
    public function saveCard(Request $request, ?SparkCard $card = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $text = ['required', 'array:en,zu', 'size:2'];
        $data = $request->validate([
            'area' => ['required', Rule::exists('strength_areas', 'key')], 'icon' => ['required', 'string', 'max:8'],
            'prompt' => $text, 'prompt.*' => ['required', 'string', 'max:200', 'regex:/\{name\}/'],
            'noticed' => $text, 'noticed.*' => ['required', 'string', 'max:120'],
            'status' => ['required', Rule::in(['published', 'withdrawn'])],
        ], ['prompt.*.regex' => 'Use {name} where the child’s name goes.']);
        $card = $card ?? new SparkCard(['source' => 'hq']);
        $card->fill($data)->save();
        activity('strengths')->causedBy($request->user())->withProperties(['card' => $card->uuid, 'status' => $card->status])->event('spark_card_saved')->log('Spark Card saved');

        return back()->with('status', 'Spark Card saved.');
    }

    public function generateCards(Request $request, SparkCardGenerator $generator): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $area = $request->validate(['area' => ['required', Rule::exists('strength_areas', 'key')]])['area'];
        if (! $generator->available()) {
            return back()->with('error', 'Connect an AI provider in Integrations first.');
        }
        $n = $generator->generate((string) $area, 2);

        return back()->with('status', $n > 0 ? "{$n} new Spark Card(s) written and checked." : 'No card passed the checks this time; see the rejected ones below.');
    }

    public function updateSubject(Request $request, Subject $subject): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $areas = DB::table('strength_areas')->pluck('id')->all();
        $data = $request->validate(['weights' => ['present', 'array'], 'weights.*' => ['nullable', 'numeric', 'min:0', 'max:1']]);
        DB::transaction(function () use ($subject, $data, $areas): void {
            DB::table('subject_strength_areas')->where('subject_id', $subject->id)->delete();
            foreach ($data['weights'] as $area => $weight) {
                if (in_array((int) $area, $areas, true) && $weight !== null && (float) $weight > 0) {
                    DB::table('subject_strength_areas')->insert(['subject_id' => $subject->id, 'strength_area_id' => (int) $area, 'weight' => round((float) $weight, 2)]);
                }
            }
        });
        activity('strengths')->causedBy($request->user())->withProperties(['subject' => $subject->code])->event('subject_map_saved')->log('Strength subject map saved');

        return back()->with('status', "{$subject->name} saved.");
    }
}
