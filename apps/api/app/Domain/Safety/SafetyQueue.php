<?php

declare(strict_types=1);

namespace App\Domain\Safety;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Trust & Safety centre (Sprint 11D, S11-6). Pulls everything flagged into
 * one queue with an owner, a status, notes and an audit trail:
 *
 * - content_report: a learner or parent reported a lesson or question;
 * - lum_flag: Lum AI's safety check flagged a conversation (metadata only);
 * - lum_wording: a learner or parent reported Lumi's wording;
 * - evidence: a Make & show upload failed for faces, personal details or safety.
 *
 * Cases never copy a learner's words. Closing a case closes its source
 * where the source has a state (content reports, flagged conversations).
 */
final class SafetyQueue
{
    public const SOURCES = ['content_report', 'lum_flag', 'lum_wording', 'evidence', 'sim_flag'];

    public const STATUSES = ['open', 'in_review', 'resolved', 'dismissed'];

    /** Evidence failures worth a person's look (not "too long" or "try later"). */
    private const EVIDENCE_REASONS = ['faces', 'personal', 'unsafe'];

    /** Adds new flags as cases; returns how many were added. */
    public function sync(): int
    {
        $rows = [];
        foreach (DB::table('content_reports')->join('content_items', 'content_items.id', '=', 'content_reports.content_item_id')->join('topics', 'topics.id', '=', 'content_items.topic_id')
            ->whereNull('content_reports.resolved_at')->limit(500)->get(['content_reports.id', 'content_reports.reason', 'content_reports.learner_profile_id', 'content_reports.created_at', 'topics.title', 'content_items.type']) as $r) {
            $rows[] = $this->row('content_report', (int) $r->id, 'content:'.$r->reason, "Reported {$r->type} in “{$r->title}”: ".str_replace('_', ' ', (string) $r->reason), $r->learner_profile_id, $r->reason === 'inappropriate' ? 'urgent' : 'normal', (string) $r->created_at);
        }
        foreach (DB::table('ai_conversations')->where('flagged', true)->whereNull('reviewed_at')->limit(500)->get(['id', 'learner_profile_id', 'created_at', 'context_type']) as $c) {
            $rows[] = $this->row('lum_flag', (int) $c->id, 'lum:safety', 'Lum AI safety check flagged a conversation ('.$c->context_type.' chat). Open HQ → AI to review under-14 chats; 14+ chats stay private.', $c->learner_profile_id, 'urgent', (string) $c->created_at);
        }
        foreach (DB::table('ai_messages')->where('flags->reported', true)->limit(500)->get(['id', 'learner_profile_id', 'created_at']) as $m) {
            $rows[] = $this->row('lum_wording', (int) $m->id, 'lum:wording', 'Lumi’s wording was reported and replaced automatically. Check the glossary terms it used.', $m->learner_profile_id, 'normal', (string) $m->created_at);
        }
        foreach (DB::table('challenge_evidence')->where('status', 'failed')->whereIn('checks->why', self::EVIDENCE_REASONS)->limit(500)->get(['id', 'learner_profile_id', 'kind', 'checks', 'created_at']) as $e) {
            $why = (string) (json_decode((string) $e->checks, true)['why'] ?? 'unsafe');
            $rows[] = $this->row('evidence', (int) $e->id, 'evidence:'.$why, "A Make & show {$e->kind} was blocked automatically ({$why}). It was never shown to anyone.", $e->learner_profile_id, $why === 'unsafe' ? 'urgent' : 'normal', (string) $e->created_at);
        }

        foreach (DB::table('simulation_runs')->join('career_simulations', 'career_simulations.id', '=', 'simulation_runs.career_simulation_id')->where('simulation_runs.flagged', true)->whereNull('simulation_runs.reviewed_at')->limit(500)
            ->get(['simulation_runs.id', 'simulation_runs.learner_profile_id', 'simulation_runs.created_at', 'career_simulations.key']) as $r) {
            $rows[] = $this->row('sim_flag', (int) $r->id, 'simulation:safety', "The safety check flagged a career simulation role-play ({$r->key}). The message was blocked or answered with the caring reply.", $r->learner_profile_id, 'urgent', (string) $r->created_at);
        }

        return $rows === [] ? 0 : DB::table('safety_cases')->insertOrIgnore($rows);
    }

    /** Assign, change status, or add a note. */
    public function update(string $uuid, User $by, ?string $status, ?bool $takeOwnership, ?string $note): void
    {
        $case = DB::table('safety_cases')->where('uuid', $uuid)->first() ?? abort(404);
        if ($status !== null && ! in_array($status, self::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }
        $notes = (array) json_decode((string) ($case->notes ?? '[]'), true);
        $changes = ['updated_at' => now()];
        $log = [];
        if ($takeOwnership === true) {
            $changes['owner_user_id'] = $by->id;
            $log[] = 'took the case';
            if ($case->status === 'open' && $status === null) {
                $status = 'in_review';
            }
        }
        if ($status !== null && $status !== $case->status) {
            $changes['status'] = $status;
            $changes['closed_at'] = in_array($status, ['resolved', 'dismissed'], true) ? now() : null;
            $log[] = "status {$case->status} → {$status}";
            if (in_array($status, ['resolved', 'dismissed'], true)) {
                $this->closeSource((string) $case->source, (int) $case->source_id, $status, $by);
            }
        }
        if ($note !== null && trim($note) !== '') {
            $notes[] = ['by' => $by->name, 'at' => now()->toIso8601String(), 'text' => mb_substr(trim($note), 0, 1000)];
            $changes['notes'] = json_encode($notes);
            $log[] = 'added a note';
        }
        DB::table('safety_cases')->where('id', $case->id)->update($changes);
        activity('safety')->causedBy($by)->withProperties(['case' => $uuid, 'source' => $case->source, 'changes' => $log])->event('safety_case_updated')->log('Safety case updated');
    }

    private function closeSource(string $source, int $id, string $status, User $by): void
    {
        match ($source) {
            'content_report' => DB::table('content_reports')->where('id', $id)->whereNull('resolved_at')->update(['resolved_at' => now(), 'resolution' => $status === 'dismissed' ? 'kept' : 'reviewed', 'updated_at' => now()]),
            'lum_flag' => DB::table('ai_conversations')->where('id', $id)->whereNull('reviewed_at')->update(['reviewed_at' => now(), 'reviewed_by' => $by->id]),
            'sim_flag' => DB::table('simulation_runs')->where('id', $id)->whereNull('reviewed_at')->update(['reviewed_at' => now()]),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function row(string $source, int $id, string $category, string $summary, mixed $learner, string $priority, string $opened): array
    {
        return ['uuid' => (string) Str::uuid(), 'source' => $source, 'source_id' => $id, 'category' => $category, 'summary' => mb_substr($summary, 0, 300),
            'learner_profile_id' => is_numeric($learner) ? (int) $learner : null, 'priority' => $priority, 'status' => 'open', 'opened_at' => $opened, 'created_at' => now(), 'updated_at' => now()];
    }
}
