<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Access\Role;
use App\Models\LearnerProfile;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in account: roles, the children a parent manages, or a teen's
 * own learner profile.
 *
 * @mixin User
 */
final class AccountResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $learners = $this->hasRole(Role::Parent->value)
            ? $this->learners()->with('grade')->orderBy('date_of_birth')->get()
            : LearnerProfile::query()->with('grade')->where('user_id', $this->id)->get();

        return [
            'name' => $this->name,
            'email' => $this->email,
            'phone_masked' => $this->phone !== null ? PhoneNumber::mask($this->phone) : null,
            'locale' => $this->locale,
            'roles' => $this->getRoleNames()->values(),
            'has_password' => $this->password !== null,
            'has_parent_pin' => $this->parent_pin !== null,
            'learners' => LearnerResource::collection($learners)->resolve($request),
        ];
    }
}
