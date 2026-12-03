<?php

namespace App\Actions;

use App\Models\User;
use App\Services\Auth\AppleIdentity;

/**
 * Deleting an account, wherever it is asked for.
 *
 * The web settings page and the mobile app both come through here so neither
 * can skip a step: the Apple grant is revoked (App Store review requires it),
 * every bearer token goes, and the user row is removed, which cascades to the
 * companies they own.
 *
 * Store subscriptions are not cancelled: Apple and Google own those, and the
 * app tells the user to cancel them in the store before deleting.
 */
class DeleteAccount
{
    public function __construct(private AppleIdentity $apple) {}

    public function handle(User $user): void
    {
        if ($user->apple_refresh_token) {
            $this->apple->revoke($user->apple_refresh_token);
        }

        $user->tokens()->delete();

        $user->delete();
    }
}
