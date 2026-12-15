<?php

declare(strict_types=1);

namespace App\Domain\Consent;

/**
 * Separate, specific consents a guardian gives per learner (POPIA s35 –
 * processing a child's personal information needs a competent person's consent).
 */
enum ConsentPurpose: string
{
    case Account = 'account';
    case AiTutor = 'ai_tutor';
    case VoiceInput = 'voice_input';
    case LiveSessions = 'live_sessions';
    case SchoolSharing = 'school_sharing';
    case Marketing = 'marketing';

    /** Consents a learner cannot use Lumora without. */
    public function isRequired(): bool
    {
        return $this === self::Account;
    }

    public function description(): string
    {
        return match ($this) {
            self::Account => 'Create and run a Lumora learner profile for my child.',
            self::AiTutor => 'Let my child ask Lum AI for help with their schoolwork.',
            self::VoiceInput => 'Let my child answer and ask questions by voice.',
            self::LiveSessions => 'Let my child join live classes and mentor sessions.',
            self::SchoolSharing => 'Share my child’s progress with their school through School Hub.',
            self::Marketing => 'Send me news and offers from Lumora.',
        };
    }
}
