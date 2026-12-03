<?php

use App\Models\Company;
use App\Models\Currency;
use App\Models\Plan;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;

/* ---------------------------------------------------------- Apple sign-in -- */

/**
 * A throwaway RSA key standing in for Apple's, published as a JWKS so the
 * verifier runs its real signature check.
 *
 * @return array{0: string, 1: array<string, mixed>}
 */
function appleTestKey(): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    $details = openssl_pkey_get_details($key);

    $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

    return [$private, ['keys' => [[
        'kty' => 'RSA', 'kid' => 'test-kid', 'use' => 'sig', 'alg' => 'RS256',
        'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e']),
    ]]]];
}

/** @param  array<string, mixed>  $claims */
function appleToken(string $private, array $claims = []): string
{
    return JWT::encode([
        'iss' => 'https://appleid.apple.com',
        'aud' => 'com.resonantt.nilo',
        'sub' => 'apple-001',
        'email' => 'mwansa@example.com',
        'email_verified' => 'true',
        'iat' => now()->timestamp,
        'exp' => now()->addMinutes(10)->timestamp,
        ...$claims,
    ], $private, 'RS256', 'test-kid');
}

beforeEach(function () {
    Cache::forget('apple.jwks');
    config()->set('services.apple.client_ids', ['com.resonantt.nilo']);
    config()->set('services.apple.team_id', null);
});

it('creates an account on the free plan for a first apple sign-in', function () {
    Plan::factory()->create(['slug' => 'free', 'is_active' => true]);
    [$private, $jwks] = appleTestKey();
    Http::fake(['appleid.apple.com/auth/keys' => Http::response($jwks)]);

    $this->postJson(route('api.v1.auth.apple'), [
        'identity_token' => appleToken($private),
        'name' => 'Mwansa Banda',
        'device_name' => 'iPhone',
    ])->assertSuccessful()->assertJsonStructure(['token', 'user' => ['id']]);

    $user = User::where('email', 'mwansa@example.com')->firstOrFail();

    expect($user->apple_id)->toBe('apple-001')
        ->and($user->name)->toBe('Mwansa Banda')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->activePlan()?->slug)->toBe('free');
});

it('links an existing account by email instead of duplicating it', function () {
    [$private, $jwks] = appleTestKey();
    Http::fake(['appleid.apple.com/auth/keys' => Http::response($jwks)]);
    $user = User::factory()->create(['email' => 'mwansa@example.com']);

    $this->postJson(route('api.v1.auth.apple'), ['identity_token' => appleToken($private)])
        ->assertSuccessful()
        ->assertJsonPath('user.id', $user->id);

    expect($user->fresh()->apple_id)->toBe('apple-001')->and(User::count())->toBe(1);
});

it('rejects a token addressed to another app', function () {
    [$private, $jwks] = appleTestKey();
    Http::fake(['appleid.apple.com/auth/keys' => Http::response($jwks)]);

    $this->postJson(route('api.v1.auth.apple'), [
        'identity_token' => appleToken($private, ['aud' => 'com.someone.else']),
    ])->assertStatus(422)->assertJsonValidationErrors('identity_token');

    expect(User::count())->toBe(0);
});

it('rejects a token signed by a key apple did not publish', function () {
    [, $jwks] = appleTestKey();
    [$otherPrivate] = appleTestKey();
    Http::fake(['appleid.apple.com/auth/keys' => Http::response($jwks)]);

    $this->postJson(route('api.v1.auth.apple'), ['identity_token' => appleToken($otherPrivate)])
        ->assertStatus(422);
});

/* -------------------------------------------------------- Account deletion -- */

it('deletes a password account once the password is confirmed', function () {
    $user = User::factory()->create(['password' => 'secret-password']);
    $headers = apiHeaders($user);

    $this->withHeaders($headers)->deleteJson(route('api.v1.me.destroy'), ['password' => 'wrong'])
        ->assertStatus(422)->assertJsonValidationErrors('password');

    expect(User::find($user->id))->not->toBeNull();

    $this->withHeaders($headers)->deleteJson(route('api.v1.me.destroy'), ['password' => 'secret-password'])
        ->assertSuccessful();

    expect(User::find($user->id))->toBeNull()
        ->and(PersonalAccessToken::where('tokenable_id', $user->id)->count())->toBe(0);
});

it('lets an account with no password confirm deletion with its email', function () {
    $user = User::factory()->create(['password' => null, 'google_id' => 'g-1']);

    $this->withHeaders(apiHeaders($user))
        ->deleteJson(route('api.v1.me.destroy'), ['email' => strtoupper($user->email)])
        ->assertSuccessful();

    expect(User::find($user->id))->toBeNull();
});

it('revokes the apple grant when an apple account is deleted', function () {
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 384]);
    openssl_pkey_export($key, $ecPrivate);
    config()->set('services.apple.team_id', 'TEAM123');
    config()->set('services.apple.key_id', 'KEY123');
    config()->set('services.apple.private_key', $ecPrivate);
    Http::fake(['appleid.apple.com/auth/revoke' => Http::response()]);

    $user = User::factory()->create(['password' => null]);
    $user->forceFill(['apple_id' => 'apple-001', 'apple_refresh_token' => 'refresh-abc'])->save();

    $this->withHeaders(apiHeaders($user))
        ->deleteJson(route('api.v1.me.destroy'), ['email' => $user->email])
        ->assertSuccessful();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/auth/revoke')
        && $request['token'] === 'refresh-abc');
});

/* -------------------------------------------------------- Company creation -- */

it('creates a company with its default templates from the app', function () {
    $user = activeSubscriber(dpoPlan(['max_companies' => 3]));
    $user->forceFill(['email_verified_at' => now()])->save();
    Currency::query()->updateOrCreate(['code' => 'ZMW'], [
        'name' => 'Zambian Kwacha', 'symbol' => 'K', 'precision' => 2, 'is_active' => true,
    ]);

    $response = $this->withHeaders(apiHeaders($user))->postJson(route('api.v1.companies.store'), [
        'name' => 'Kabwe Traders',
        'type' => 'products',
        'currency_code' => 'zmw',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Kabwe Traders')
        ->assertJsonPath('data.is_owner', true);

    $company = Company::findOrFail($response->json('data.id'));

    expect($company->currency_code)->toBe('ZMW')
        ->and($user->fresh()->current_company_id)->toBe($company->id)
        ->and(App\Models\InvoiceTemplate::where('company_id', $company->id)->exists())->toBeTrue();
});

it('answers 402 when the plan covers no more companies', function () {
    $user = activeSubscriber(dpoPlan(['max_companies' => 0]));
    $user->forceFill(['email_verified_at' => now()])->save();

    $this->withHeaders(apiHeaders($user))->postJson(route('api.v1.companies.store'), [
        'name' => 'Kabwe Traders', 'type' => 'products', 'currency_code' => 'ZMW',
    ])->assertStatus(402)->assertJsonPath('error', 'plan_limit_reached');
});
