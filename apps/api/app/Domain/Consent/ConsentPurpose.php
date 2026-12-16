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

    /** Plain-language "what this means" text, shown under each choice (draft until legal review). */
    public function explanation(): string
    {
        return match ($this) {
            self::Account => 'We keep your child’s name, date of birth, grade and learning progress so Lumora can teach at the right level. We never sell personal information, and it stays in South Africa. You can close the profile at any time; it is deleted for good after 30 days.',
            self::AiTutor => 'Your child can ask Lum AI, Lumora’s AI coach, for hints and explanations. Lum AI uses approved Lumora lessons, never helps during tests, and says it is an AI. You will see progress; from age 14, chats are private to your child.',
            self::VoiceInput => 'Your child can speak instead of typing. Voice is turned into text to answer the question and is not kept as a recording.',
            self::LiveSessions => 'Your child can join live lessons with vetted teachers and mentors. Sessions happen inside Lumora, are recorded for safety, and you approve bookings for children under 13.',
            self::SchoolSharing => 'If your child’s school uses Lumora School Hub, it can see your child’s progress, weak topics and time on Lumora. Schools never see private chats or payments.',
            self::Marketing => 'We may send you news, tips and offers about Lumora. You can stop these at any time. This is about you, not your child.',
        };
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
