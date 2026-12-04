<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\Concerns\IssuesApiTokens;
use App\Http\Controllers\Controller;
use App\Services\Auth\AppleAccountLinker;
use App\Services\Auth\AppleIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Native Sign in with Apple.
 *
 * The iOS app signs in with Apple itself and hands over the identity token,
 * which is verified here and swapped for a bearer token. Apple only sends the
 * user's name on the very first sign-in, and only to the device, so the app
 * forwards it alongside the token.
 */
class AppleTokenController extends Controller
{
    use IssuesApiTokens;

    public function store(Request $request, AppleIdentity $apple, AppleAccountLinker $accounts): JsonResponse
    {
        $request->validate([
            'identity_token' => ['required', 'string'],
            'authorization_code' => ['nullable', 'string'],
            'name' => ['nullable', 'string', 'max:255'],
            'intent' => ['nullable', 'in:login,register'],
            'terms' => ['nullable', 'boolean'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $claims = $apple->verify($request->string('identity_token')->value());

        $email = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? ($claims['email'] ?? null)
            : null;

        $user = $accounts->find($claims['sub'], $email);

        if (! $user) {
            // Unlike Google, Apple users are created on first sign-in whatever
            // the intent: Apple's guidelines expect the button to just work,
            // and there is no separate "sign up with Apple" step to send them to.
            if (! $email) {
                throw ValidationException::withMessages([
                    'identity_token' => 'Apple did not share an email address. Please sign up with email instead.',
                ]);
            }

            if ($request->input('intent') === 'register' && ! $request->boolean('terms')) {
                throw ValidationException::withMessages([
                    'terms' => 'You must agree to the Terms and Conditions to create an account.',
                ]);
            }

            $user = $accounts->create($claims['sub'], $email, $request->input('name'));
        }

        if ($code = $request->input('authorization_code')) {
            $refreshToken = $apple->exchange($code, (string) $claims['aud']);

            if ($refreshToken) {
                $user->forceFill(['apple_refresh_token' => $refreshToken])->save();
            }
        }

        return $this->issueToken($user, $request->string('device_name')->value());
    }
}
