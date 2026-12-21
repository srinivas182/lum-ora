<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Lessons\LessonRoom;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** LiveKit webhooks (Sprint 17C): recording finished or failed. Signed with the LiveKit API secret. */
final class LiveKitWebhookController extends Controller
{
    public function __invoke(Request $request, LessonRoom $room): Response
    {
        return $room->webhook($request->getContent(), (string) $request->header('Authorization', ''))
            ? response()->noContent()
            : response('Invalid signature', 401);
    }
}
