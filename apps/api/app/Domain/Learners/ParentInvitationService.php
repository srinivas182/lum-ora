<?php

declare(strict_types=1);

namespace App\Domain\Learners;

use App\Domain\Identity\OtpException;
use App\Domain\Identity\OtpService;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\OutboundMessage;
use App\Models\LearnerProfile;
use App\Models\ParentInvitation;
use App\Support\PhoneNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Teen-start (addition R5): a learner aged 13–18 asks a parent to join. The
 * parent gets a link by SMS or email; signing up through it pre-fills the
 * child's card. Nothing about the teen is stored beyond what the parent needs.
 */
final class ParentInvitationService
{
    public const VALID_DAYS = 7;

    public function __construct(private readonly MessageRouter $router, private readonly LearnerService $learners) {}

    /** @return array{invitation: ParentInvitation, token: string} */
    public function create(string $teenFirstName, string $teenDateOfBirth, string $parentDestinationInput, ?string $ip): array
    {
        $dob = $this->learners->validDateOfBirth($teenDateOfBirth);
        if ((int) $dob->diffInYears(Carbon::today()) < LearnerProfile::OWN_LOGIN_MIN_AGE) {
            throw ValidationException::withMessages(['date_of_birth' => 'Ask a parent to sign up for you. Learners can start on their own from age 13.']);
        }

        $destination = OtpService::normaliseDestination($parentDestinationInput)
            ?? throw ValidationException::withMessages(['parent_destination' => "Enter your parent's mobile number or email address."]);

        foreach (['invite-ip:'.$ip => 5, 'invite-dest:'.OtpService::hashDestination($destination) => 3] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw OtpException::tooMany(RateLimiter::availableIn($key));
            }
            RateLimiter::hit($key, 3600);
        }

        $channel = match (true) {
            str_contains($destination, '@') => IntegrationCategory::Email,
            PhoneNumber::isSouthAfrican($destination) && $this->router->available(IntegrationCategory::Sms) => IntegrationCategory::Sms,
            default => null,
        };
        if ($channel === null || ! $this->router->available($channel)) {
            throw ValidationException::withMessages(['parent_destination' => "We can't send to that number yet. Try your parent's email address."]);
        }

        $token = Str::random(40);
        $name = trim(strip_tags($teenFirstName));
        $invitation = ParentInvitation::create([
            'token_hash' => hash('sha256', $token),
            'teen_first_name' => $name,
            'teen_date_of_birth' => $dob->toDateString(),
            'parent_destination' => $destination,
            'parent_destination_masked' => PhoneNumber::maskAny($destination),
            'expires_at' => now()->addDays(self::VALID_DAYS),
            'ip_address' => $ip,
        ]);

        $url = url('/join/'.$token);
        $this->router->send(new OutboundMessage(
            channel: $channel,
            to: $destination,
            text: "{$name} would like to join Lumora, a South African learning app. Only a parent or guardian can set up the account and give consent: {$url} (link valid for 7 days). If you don't know about this, ignore this message.",
            purpose: 'parent_invite',
            subject: "{$name} invited you to Lumora",
        ));

        return ['invitation' => $invitation, 'token' => $token];
    }

    public function findOpen(string $token): ?ParentInvitation
    {
        $invitation = ParentInvitation::query()->where('token_hash', hash('sha256', $token))->first();

        return $invitation !== null && $invitation->isOpen() ? $invitation : null;
    }
}
