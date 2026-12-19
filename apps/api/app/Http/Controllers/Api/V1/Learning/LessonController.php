<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Content\ContentReports;
use App\Domain\Curriculum\CurriculumAccess;
use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\LearnerProfile;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * A topic's published explanation and worked examples (S3-10), and "Report
 * a problem" on any item. Practice questions are served by the coach player
 * from Sprint 4, never as a list.
 */
final class LessonController extends Controller
{
    public function __construct(private readonly CurriculumAccess $access) {}

    public function show(LearnerProfile $learner, Topic $topic): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->access->canRead($learner, $topic), 404);

        $hidden = ContentReport::query()->where('learner_profile_id', $learner->id)->pluck('content_item_id');
        $language = $learner->home_language && ContentItem::query()->where('topic_id', $topic->id)->where('language', $learner->home_language)->where('status', 'published')->exists()
            ? $learner->home_language : 'en';
        $items = ContentItem::query()->where('topic_id', $topic->id)->where('language', $language)->where('status', 'published')
            ->whereIn('type', ['explanation', 'worked_example'])->whereNotIn('id', $hidden)->with('publishedVersion')->orderBy('id')->get();

        $present = fn (ContentItem $i): array => ['uuid' => $i->uuid, 'type' => $i->type, 'body' => $i->publishedVersion?->body];

        return response()->json(['data' => [
            'topic' => ['uuid' => $topic->uuid, 'title' => $topic->title],
            'language' => $language,
            'explanation' => ($e = $items->firstWhere('type', 'explanation')) !== null ? $present($e) : null,
            'worked_examples' => $items->where('type', 'worked_example')->values()->map($present),
            // S3-6: a topic without published content says "Coming soon", never disappears.
            'coming_soon' => $items->isEmpty(),
        ]]);
    }

    public function report(Request $request, LearnerProfile $learner, ContentItem $item, ContentReports $reports): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($item->status === 'published' && $this->access->canRead($learner, $item->topic), 404);
        $data = $request->validate([
            'reason' => ['required', Rule::in(ContentReport::REASONS)],
            'details' => ['nullable', 'string', 'max:500'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $reports->report($item, $learner, $user, $data['reason'], $data['details'] ?? null);

        return response()->json(['data' => ['hidden' => true, 'message' => 'Thanks for telling us. We’ve taken this away and will check it.']], 201);
    }
}
