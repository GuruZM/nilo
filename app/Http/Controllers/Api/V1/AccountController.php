<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\DeleteAccount;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * In-app account deletion, which both app stores require of any app that
 * lets people sign up.
 *
 * A password account confirms with its password, the same as the web. An
 * account made through Google or Apple may never have set one, so it confirms
 * by typing its own email address instead.
 */
class AccountController extends Controller
{
    public function destroy(Request $request, DeleteAccount $deleter): JsonResponse
    {
        $user = $request->user();

        if ($user->password) {
            $request->validate(['password' => ['required', 'string']]);

            if (! Hash::check($request->string('password')->value(), $user->password)) {
                throw ValidationException::withMessages([
                    'password' => 'The password is incorrect.',
                ]);
            }
        } else {
            $request->validate(['email' => ['required', 'string']]);

            if (strcasecmp(trim($request->string('email')->value()), $user->email) !== 0) {
                throw ValidationException::withMessages([
                    'email' => 'Type the email address on this account to confirm.',
                ]);
            }
        }

        $deleter->handle($user);

        return response()->json(['message' => 'Your account has been deleted.']);
    }
}
