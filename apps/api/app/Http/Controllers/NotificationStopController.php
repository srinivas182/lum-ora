<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** One-tap opt-out from a message type (Sprint 6D), from a signed link in the message itself. */
final class NotificationStopController extends Controller
{
    public function __invoke(Request $request, User $user, string $type): Response
    {
        abort_unless($request->hasValidSignature(), 403);
        $definition = DB::table('notification_types')->where('key', $type)->first();
        abort_if($definition === null || ! $definition->can_opt_out, 404);
        foreach ((array) json_decode((string) $definition->channels, true) as $channel) {
            DB::table('notification_preferences')->updateOrInsert(['user_id' => $user->id, 'learner_profile_id' => null, 'type' => $type, 'channel' => $channel], ['enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        activity('notifications')->performedOn($user)->event('opt_out')->withProperties(['type' => $type, 'via' => 'link'])->log('Opted out by link');

        return Inertia::render('NotificationStopped', ['label' => $definition->label]);
    }
}
