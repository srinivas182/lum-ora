<?php

declare(strict_types=1);

namespace App\Domain\Access;

/** Platform roles (Spatie Permission). Permissions per role arrive with each portal. */
enum Role: string
{
    case HqAdmin = 'hq_admin';
    case ContentEditor = 'content_editor';
    case ContentReviewer = 'content_reviewer';
    case Support = 'support';
    case Parent = 'parent';
    case Learner = 'learner';
    case Teacher = 'teacher';
    case Mentor = 'mentor';
    case SchoolAdmin = 'school_admin';
    case SchoolEducator = 'school_educator';
    case Judge = 'judge';
    case Host = 'host'; // Sprint 21A: partner organisations

    /** Lumora HQ team roles: web console only, password + mandatory 2FA, never phone codes. */
    public function isStaff(): bool
    {
        return in_array($this, self::staff(), true);
    }

    /** @return list<self> */
    public static function staff(): array
    {
        return [self::HqAdmin, self::ContentEditor, self::ContentReviewer, self::Support];
    }

    /** @return list<string> */
    public static function staffValues(): array
    {
        return array_map(fn (self $role): string => $role->value, self::staff());
    }

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
