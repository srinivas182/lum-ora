<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Speech\SpeechService;
use App\Http\Controllers\Controller;
use App\Models\ContentItem;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Read-aloud for a piece of published content (Sprint 4D). */
final class SpeechController extends Controller
{
    public function __construct(private readonly SpeechService $speech) {}

    public function show(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        $data = $request->validate(['item' => ['required', 'uuid'], 'part' => ['required', 'string', 'regex:/^(read_aloud|stem|problem|paragraph:\d{1,2}|step:\d{1,2})$/']]);
        $item = ContentItem::query()->with('publishedVersion')->where('uuid', $data['item'])->where('status', 'published')->firstOrFail();
        $text = $this->speech->textOf($item, $data['part']);
        abort_if($text === null, 404);
        $url = $this->speech->clipUrl($text, $item->language);

        return response()->json(['data' => $url === null ? ['source' => 'device'] : ['source' => 'server', 'url' => $url]]);
    }

    /** The cached clip behind a signed link. */
    public function clip(string $hash): Response
    {
        abort_unless(preg_match('/^[a-f0-9]{40}$/', $hash) === 1 && Storage::disk('local')->exists("speech/{$hash}.mp3"), 404);

        return Storage::disk('local')->response("speech/{$hash}.mp3", 'read-aloud.mp3', ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'private, max-age=1800']);
    }
}
