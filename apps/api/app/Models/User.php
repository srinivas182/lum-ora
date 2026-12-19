<?php

namespace App\Models;

use Database\Factories\UserFactory;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $password
 * @property string $locale
 * @property string $quiet_start
 * @property string $quiet_end
 * @property string $status
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $parent_pin
 * @property Carbon|null $last_login_at
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $phone_verified_at
 * @property Carbon|null $created_at
 */
#[Fillable(['name', 'email', 'phone', 'password', 'locale', 'status', 'quiet_start', 'quiet_end'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'parent_pin'])]
class User extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken|TransientToken> */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'parent_pin' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
        ];
    }

    /**
     * Learner profiles this user is the guardian of.
     *
     * @return HasMany<LearnerProfile, $this>
     */
    /**
     * Token abilities apply to app tokens. A portal session (web guard, no
     * token) has the full scope of the account's roles.
     */
    /**
     * Token abilities for the app; a website session has full scope, except
     * while a child is learning on a parent's browser ("child mode", set by
     * LearnController): then it acts like that child's own session token.
     */
    public function canUseAbility(string $ability): bool
    {
        // App tokens carry their own abilities; Sanctum gives website (cookie)
        // requests a TransientToken, which is the session and follows child mode.
        if ($this->accessToken instanceof PersonalAccessToken) {
            return $this->accessToken->can($ability);
        }
        $child = self::webChildMode();

        return $child === null || $ability === 'learner:'.$child;
    }

    /** The learner uuid of the child currently learning on this browser, if any. */
    public static function webChildMode(): ?string
    {
        $request = request();
        if (! $request->hasSession()) {
            return null;
        }
        $child = $request->session()->get('learn.child');

        return is_string($child) ? $child : null;
    }

    /** @return HasMany<LearnerProfile, $this> */
    public function learners(): HasMany
    {
        return $this->hasMany(LearnerProfile::class, 'guardian_user_id');
    }
}
