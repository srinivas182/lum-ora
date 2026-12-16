<?php

declare(strict_types=1);

namespace App\Domain\Identity;

enum OtpPurpose: string
{
    case SignUp = 'sign_up';
    case SignIn = 'sign_in';
    case VerifyPhone = 'verify_phone';
    case VerifyEmail = 'verify_email';
    case ResetPassword = 'reset_password';
    case LinkTeen = 'link_teen';

    /** Purposes anyone may start from the public sign-in and sign-up screens. */
    public function isPublic(): bool
    {
        return in_array($this, [self::SignUp, self::SignIn, self::ResetPassword], true);
    }

    public function messageText(string $code): string
    {
        $lead = match ($this) {
            self::SignUp => 'Welcome to Lumora! Your sign-up code is',
            self::ResetPassword => 'Your Lumora password reset code is',
            self::LinkTeen => 'Your parent is setting up your own Lumora login. Your code is',
            default => 'Your Lumora code is',
        };

        return "{$lead} {$code}. It expires in 10 minutes. Never share it with anyone, not even Lumora staff.";
    }

    public function emailSubject(): string
    {
        return match ($this) {
            self::ResetPassword => 'Reset your Lumora password',
            self::SignUp => 'Your Lumora sign-up code',
            default => 'Your Lumora code',
        };
    }
}
