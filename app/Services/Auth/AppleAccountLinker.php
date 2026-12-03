<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;

/**
 * Resolves an Apple identity to a local account.
 *
 * Mirrors {@see GoogleAccountLinker}: a match on email links the Apple id to
 * the existing account rather than creating a duplicate. Apple may hand out a
 * private relay address instead of the real one, in which case no email match
 * is possible and a new account is the correct outcome.
 */
class AppleAccountLinker
{
    public function find(string $appleId, ?string $email): ?User
    {
        $user = User::query()
            ->where('apple_id', $appleId)
            ->when($email, fn ($query) => $query->orWhere('email', $email))
            ->first();

        if ($user && ! $user->apple_id) {
            $user->forceFill(['apple_id' => $appleId])->save();
        }

        return $user;
    }

    /** The email is taken as verified: Apple only issues verified addresses. */
    public function create(string $appleId, string $email, ?string $name = null): User
    {
        $user = User::create([
            'name' => $name ?: str($email)->before('@')->headline()->value(),
            'email' => $email,
        ]);

        $user->forceFill([
            'apple_id' => $appleId,
            'email_verified_at' => now(),
        ])->save();

        event(new Registered($user));

        $user->subscribeToFreePlan();

        return $user;
    }
}
