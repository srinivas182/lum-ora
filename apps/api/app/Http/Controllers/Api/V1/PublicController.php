<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Learners\ParentInvitationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Public endpoints: the School/Teacher waitlist and teen-start parent invitations. */
final class PublicController extends Controller
{
    public function waitlist(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', 'in:school,teacher'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'name' => ['nullable', 'string', 'max:120'],
            'organisation' => ['nullable', 'string', 'max:160'],
        ]);

        DB::table('waitlist_entries')->updateOrInsert(
            ['role' => $data['role'], 'email' => mb_strtolower($data['email'])],
            ['name' => $data['name'] ?? null, 'organisation' => $data['organisation'] ?? null, 'updated_at' => now(), 'created_at' => now()],
        );

        $when = $data['role'] === 'school' ? 'School Hub opens to pilot schools soon' : 'Teachers can apply when Experts opens';

        return response()->json(['message' => "Thank you! {$when}, and we'll email you first."], 201);
    }

    public function invite(Request $request, ParentInvitationService $invitations): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80', "regex:/^[\\pL\\pM' .-]+$/u"],
            'date_of_birth' => ['required', 'date_format:Y-m-d'],
            'parent_destination' => ['required', 'string', 'max:191'],
        ]);

        $result = $invitations->create($data['first_name'], $data['date_of_birth'], $data['parent_destination'], $request->ip());

        return response()->json([
            'message' => 'We sent your parent a link. Ask them to open it to set up your account.',
            'sent_to' => $result['invitation']->parent_destination_masked,
        ], 201);
    }

    public function invitation(string $token, ParentInvitationService $invitations): JsonResponse
    {
        $invitation = $invitations->findOpen($token);
        abort_if($invitation === null, 404, 'This invitation has expired or was already used.');

        return response()->json([
            'first_name' => $invitation->teen_first_name,
            'date_of_birth' => $invitation->teen_date_of_birth->toDateString(),
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]);
    }
}
