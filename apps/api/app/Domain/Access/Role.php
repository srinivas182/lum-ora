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

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }
}
