<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Family;

use App\Http\Controllers\Controller;
use App\Jobs\BuildDataExport;
use App\Models\DataExportRequest;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** "Download my child's data" (POPIA access right). */
final class DataExportController extends Controller
{
    public function index(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);

        return response()->json(['data' => DataExportRequest::query()->where('learner_profile_id', $learner->id)
            ->latest()->limit(10)->get()->map(fn (DataExportRequest $e): array => $this->present($e))]);
    }

    public function store(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        /** @var User $user */
        $user = $request->user();

        $recent = DataExportRequest::query()->where('learner_profile_id', $learner->id)->where('created_at', '>', now()->subHour())->exists();
        abort_if($recent, 429, 'An export was requested in the last hour. Please wait for it to finish.');

        $export = DataExportRequest::create(['learner_profile_id' => $learner->id, 'requested_by_user_id' => $user->id, 'status' => 'queued']);
        activity('privacy')->performedOn($learner)->causedBy($user)->event('data_export_requested')->log('Data export requested');
        BuildDataExport::dispatch($export->id);

        return response()->json($this->present($export->refresh()), 202);
    }

    public function download(Request $request, LearnerProfile $learner, DataExportRequest $export): StreamedResponse
    {
        Gate::authorize('manage', $learner);
        abort_unless($export->learner_profile_id === $learner->id && $export->isDownloadable(), 404);

        if ($request->query('format') === 'pdf') {
            $pdf = preg_replace('/\.json$/', '.pdf', (string) $export->file_path);
            abort_unless(is_string($pdf) && Storage::disk('local')->exists($pdf), 404);

            return Storage::disk('local')->download($pdf, "lumora-{$learner->first_name}-data.pdf");
        }

        return Storage::disk('local')->download((string) $export->file_path, "lumora-{$learner->first_name}-data.json");
    }

    /**
     * A 10-minute signed link the app opens in the browser (the app has no file
     * storage of its own). Only the parent can ask for it.
     */
    public function link(Request $request, LearnerProfile $learner, DataExportRequest $export): JsonResponse
    {
        Gate::authorize('manage', $learner);
        abort_unless($export->learner_profile_id === $learner->id && $export->isDownloadable(), 404);
        $format = $request->input('format') === 'json' ? 'json' : 'pdf';

        return response()->json(['url' => URL::temporarySignedRoute('exports.signed', now()->addMinutes(10), ['export' => $export->id, 'format' => $format])]);
    }

    /** The signed download itself (no session or token: the signature is the permission). */
    public function signed(Request $request, DataExportRequest $export): StreamedResponse
    {
        abort_unless($export->isDownloadable(), 404);
        $learner = LearnerProfile::withTrashed()->findOrFail($export->learner_profile_id);
        $path = $request->query('format') === 'json' ? (string) $export->file_path : (string) preg_replace('/\.json$/', '.pdf', (string) $export->file_path);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, "lumora-{$learner->first_name}-data.".pathinfo($path, PATHINFO_EXTENSION));
    }

    /** @return array<string, mixed> */
    private function present(DataExportRequest $export): array
    {
        return [
            'id' => $export->id,
            'status' => $export->isDownloadable() ? 'ready' : ($export->status === 'ready' ? 'expired' : $export->status),
            'requested_at' => $export->created_at->toIso8601String(),
            'expires_at' => $export->expires_at?->toIso8601String(),
        ];
    }
}
