<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's profile information.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
        ])->validateWithBag('updateProfileInformation');

        // Demo accounts keep their demo address, so they stay blocked on a live shop.
        if ($user->isDemoAccount() && strtolower($input['email']) !== strtolower($user->email)) {
            throw ValidationException::withMessages(['email' => 'The email of a demo account cannot be changed.']);
        }

        // Same rule as My profile: changing the sign-in email needs the current password.
        if (strtolower($input['email']) !== strtolower($user->email)
            && ! Hash::check((string) ($input['current_password'] ?? ''), (string) $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Type your password to change your sign-in email.']);
        }

        // Email verification is off and User does not implement MustVerifyEmail,
        // so there is no verified-user branch: an email change is just saved.
        // If verification is ever enabled, this must clear email_verified_at
        // and re-send the verification mail on an email change.
        $user->forceFill([
            'name' => $input['name'],
            'email' => $input['email'],
        ])->save();
    }
}
