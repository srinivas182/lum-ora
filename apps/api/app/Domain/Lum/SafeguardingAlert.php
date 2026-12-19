<?php

declare(strict_types=1);

namespace App\Domain\Lum;

use App\Domain\Notifications\Notifier;
use App\Models\LearnerProfile;
use Illuminate\Support\Facades\Cache;

/**
 * Tells the parent when something their child wrote to Lumi suggests they
 * may need support (Sprint 5C; from Sprint 6C through the notifications service: push,
 * WhatsApp, SMS and e-mail, at any hour). The message never quotes the child. At most one alert a
 * day per child; HQ sees flagged conversations.
 */
final class SafeguardingAlert
{
    public function __construct(private readonly Notifier $notifier) {}

    public function send(LearnerProfile $learner): void
    {
        if (! Cache::add("lum:safeguarding:{$learner->id}", true, now()->addDay())) {
            return;
        }
        $text = "Something {$learner->first_name} wrote to Lumi suggests they may need support. Please check in with them today. "
            .'Free help, any time: Childline 116, SADAG 0800 567 567. If they are in danger, call 10111.';
        if ($learner->guardian !== null) {
            // Urgent: every channel, ignoring quiet hours (§4.3: the category only, never the child's words, at any age).
            $this->notifier->send($learner->guardian, 'safety_alert', ['title' => 'Please check in with '.$learner->first_name, 'body' => $text, 'url' => "/parent/children/{$learner->uuid}",
                'params' => [$learner->first_name]]);
        }
        activity('safeguarding')->performedOn($learner)->event('lum_at_risk')->log('Parent alerted after an at-risk message to Lum AI');
    }
}
