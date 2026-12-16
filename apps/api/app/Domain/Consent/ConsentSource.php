<?php

declare(strict_types=1);

namespace App\Domain\Consent;

/** Where a consent decision was made. */
enum ConsentSource: string
{
    case SignUp = 'sign_up';
    case Centre = 'centre';
    case Reconsent = 're_consent';
    case Close = 'close';
    case Support = 'support';
}
