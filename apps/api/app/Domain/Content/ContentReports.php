<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Jobs\RecheckReportedContent;
use App\Models\ContentItem;
use App\Models\ContentReport;
use App\Models\LearnerProfile;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * "Report a problem" (S3-9). The item disappears for the learner who
 * reported it at once. Two learners reporting it, or a failed recheck by the
 * reviewer model, withdraw it for everyone and queue a replacement.
 */
final class ContentReports
{
    public const WITHDRAW_AFTER = 2;

    public function __construct(private readonly ContentEngine $engine) {}

    public function report(ContentItem $item, LearnerProfile $learner, User $by, string $reason, ?string $details): ContentReport
    {
        try {
            $report = ContentReport::query()->create([
                'content_item_id' => $item->id,
                'content_version_id' => $item->published_version_id,
                'learner_profile_id' => $learner->id,
                'reported_by_user_id' => $by->id,
                'reason' => $reason,
                'details' => $details !== null ? mb_substr($details, 0, 500) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return ContentReport::query()->where('content_item_id', $item->id)->where('learner_profile_id', $learner->id)->firstOrFail();
        }
        $item->increment('reports_count');

        // Every learner who reported this version counts, including reports the recheck kept.
        $learners = ContentReport::query()->where('content_item_id', $item->id)->where('content_version_id', $item->published_version_id)->distinct()->count('learner_profile_id');
        if ($learners >= self::WITHDRAW_AFTER) {
            $this->resolve($item, 'regenerated');
            $this->engine->withdraw($item, 'Reported by '.$learners.' learners');
        } else {
            RecheckReportedContent::dispatch($report->id);
        }

        return $report;
    }

    /** The reviewer model looks again with the learner's report in mind. */
    public function recheck(ContentReport $report): void
    {
        $item = ContentItem::query()->find($report->content_item_id);
        if ($item === null || $item->status !== 'published' || $item->publishedVersion === null) {
            return;
        }
        $topic = Topic::query()->with(['grade', 'subject', 'outcomes'])->findOrFail($item->topic_id);
        $note = str_replace('_', ' ', $report->reason).($report->details ? ": {$report->details}" : '');
        $review = $this->engine->review($item, $item->publishedVersion, $topic, $note);
        $maths = $this->engine->verifyMaths($item->type, $item->publishedVersion->body, in_array($topic->subject->code, ['MATH', 'MATH_LIT', 'TECH_MATH'], true));

        if ($review['pass'] && $maths['pass']) {
            $report->update(['resolved_at' => now(), 'resolution' => 'kept']);

            return;
        }
        $this->resolve($item, 'regenerated');
        $this->engine->withdraw($item, 'Recheck failed after a report');
    }

    private function resolve(ContentItem $item, string $resolution): void
    {
        ContentReport::query()->where('content_item_id', $item->id)->whereNull('resolved_at')->update(['resolved_at' => now(), 'resolution' => $resolution]);
    }
}
