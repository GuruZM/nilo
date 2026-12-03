<?php

namespace App\Services\Auth;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Talks to Sign in with Apple.
 *
 * Three jobs: prove an identity token was minted by Apple for this app,
 * exchange the one-time authorisation code for a refresh token, and revoke that
 * token again when the account is deleted. The last is not optional: App Store
 * review rejects apps that delete an account without revoking its Apple grant.
 */
class AppleIdentity
{
    private const ISSUER = 'https://appleid.apple.com';

    /**
     * Verify an identity token and return its claims.
     *
     * The signature is checked against Apple's published keys; what is left is
     * that the token names this app, came from Apple, and has not expired.
     *
     * @return array<string, mixed>
     */
    public function verify(string $identityToken): array
    {
        $claims = rescue(function () use ($identityToken) {
            JWT::$leeway = 60;

            return (array) JWT::decode($identityToken, JWK::parseKeySet($this->keys(), 'RS256'));
        }, report: false);

        $audiences = (array) config('services.apple.client_ids');

        $valid = is_array($claims)
            && filled($claims['sub'] ?? null)
            && ($claims['iss'] ?? null) === self::ISSUER
            && $audiences !== []
            && in_array($claims['aud'] ?? null, $audiences, true);

        if (! $valid) {
            throw ValidationException::withMessages([
                'identity_token' => 'Unable to sign in with Apple. Please try again.',
            ]);
        }

        return $claims;
    }

    /**
     * Swap the authorisation code for a refresh token, or null when the server
     * is not configured to sign client secrets or Apple refuses the code.
     */
    public function exchange(string $authorizationCode, string $clientId, ?string $redirectUri = null): ?string
    {
        if (! $this->canSign()) {
            return null;
        }

        $response = rescue(fn () => Http::asForm()->timeout(10)->post(config('services.apple.token_url'), array_filter([
            'client_id' => $clientId,
            'client_secret' => $this->clientSecret($clientId),
            'code' => $authorizationCode,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $redirectUri,
        ])), report: false);

        return $response?->successful() ? ($response->json('refresh_token') ?: null) : null;
    }

    /** Revoke a refresh token. Failures are logged, never thrown: deletion must go ahead. */
    public function revoke(string $refreshToken): void
    {
        if (! $this->canSign()) {
            return;
        }

        foreach ((array) config('services.apple.client_ids') as $clientId) {
            try {
                $response = Http::asForm()->timeout(10)->post(config('services.apple.revoke_url'), [
                    'client_id' => $clientId,
                    'client_secret' => $this->clientSecret($clientId),
                    'token' => $refreshToken,
                    'token_type_hint' => 'refresh_token',
                ]);

                if ($response->successful()) {
                    return;
                }
            } catch (Throwable $e) {
                Log::warning('Apple token revocation failed', ['error' => $e->getMessage()]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function keys(): array
    {
        return Cache::remember('apple.jwks', now()->addHours(12), function () {
            return Http::timeout(10)->get(config('services.apple.jwks_url'))->throw()->json();
        });
    }

    private function canSign(): bool
    {
        return filled(config('services.apple.team_id'))
            && filled(config('services.apple.key_id'))
            && filled(config('services.apple.private_key'));
    }

    /** The short-lived ES256 JWT Apple accepts in place of a static secret. */
    private function clientSecret(string $clientId): string
    {
        $key = str_replace('\n', "\n", (string) config('services.apple.private_key'));

        return JWT::encode([
            'iss' => config('services.apple.team_id'),
            'iat' => now()->timestamp,
            'exp' => now()->addMinutes(5)->timestamp,
            'aud' => self::ISSUER,
            'sub' => $clientId,
        ], $key, 'ES256', (string) config('services.apple.key_id'));
    }
}
