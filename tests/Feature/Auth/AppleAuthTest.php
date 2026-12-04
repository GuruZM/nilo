<?php

use App\Models\Plan;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

const APPLE_WEB_CLIENT = 'com.resonantt.nilo.web';
const APPLE_STATE = 'state-from-session';
const APPLE_NONCE = 'nonce-from-session';

/**
 * A throwaway RSA key standing in for Apple's, published as a JWKS and faked
 * at Apple's key URL so the verifier runs its real signature check.
 */
function fakeAppleKeys(): string
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    $details = openssl_pkey_get_details($key);

    $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

    Http::fake(['appleid.apple.com/auth/keys' => Http::response(['keys' => [[
        'kty' => 'RSA', 'kid' => 'web-kid', 'use' => 'sig', 'alg' => 'RS256',
        'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e']),
    ]]])]);

    return $private;
}

/** @param  array<string, mixed>  $claims */
function appleWebIdToken(string $private, array $claims = []): string
{
    return JWT::encode([
        'iss' => 'https://appleid.apple.com',
        'aud' => APPLE_WEB_CLIENT,
        'sub' => 'apple-web-001',
        'email' => 'chileshe@example.com',
        'email_verified' => 'true',
        'nonce' => APPLE_NONCE,
        'iat' => now()->timestamp,
        'exp' => now()->addMinutes(10)->timestamp,
        ...$claims,
    ], $private, 'RS256', 'web-kid');
}

/**
 * Stands in for Apple's form post: parks the payload under a ticket the way
 * the receive leg does, then returns the GET the browser is bounced to.
 *
 * @param  array<string, string>  $payload
 * @param  array<string, mixed>  $flow
 */
function completeAppleSignIn(array $payload, array $flow = []): \Illuminate\Testing\TestResponse
{
    Cache::put('apple.callback.ticket-1', ['state' => APPLE_STATE, ...$payload], now()->addMinutes(5));

    return test()
        ->withSession(['apple_oauth' => [
            'state' => APPLE_STATE,
            'nonce' => APPLE_NONCE,
            'intent' => 'login',
            'terms' => false,
            ...$flow,
        ]])
        ->get(route('apple.callback', ['ticket' => 'ticket-1']));
}

beforeEach(function () {
    Cache::forget('apple.jwks');
    config()->set('services.apple.web_client_id', APPLE_WEB_CLIENT);
    config()->set('services.apple.client_ids', ['com.resonantt.nilo', APPLE_WEB_CLIENT]);
    config()->set('services.apple.redirect', 'https://nilo.test/auth/apple/callback');
    config()->set('services.apple.team_id', null);
});

test('the web flow is unavailable when no services id is configured', function () {
    config()->set('services.apple.web_client_id', null);

    $this->get(route('apple.redirect'))->assertNotFound();
    $this->post(route('apple.callback.receive'))->assertNotFound();
});

test('the redirect sends the user to apple with a fresh state and nonce held in the session', function () {
    $response = $this->get(route('apple.redirect', ['intent' => 'register', 'terms' => '1']));

    $flow = session('apple_oauth');
    expect($flow['intent'])->toBe('register')
        ->and($flow['terms'])->toBeTrue()
        ->and($flow['state'])->toHaveLength(40)
        ->and($flow['nonce'])->toHaveLength(40);

    $location = $response->headers->get('Location');
    expect($location)->toStartWith('https://appleid.apple.com/auth/authorize?');

    parse_str(parse_url($location, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray([
        'client_id' => APPLE_WEB_CLIENT,
        'redirect_uri' => 'https://nilo.test/auth/apple/callback',
        'response_type' => 'code id_token',
        'response_mode' => 'form_post',
        'scope' => 'name email',
        'state' => $flow['state'],
        'nonce' => $flow['nonce'],
    ]);
});

test('apple form post is parked under a ticket without starting a session', function () {
    $response = $this->post(route('apple.callback.receive'), [
        'state' => 'abc',
        'id_token' => 'token',
        'code' => 'code',
        'user' => '{"name":{"firstName":"Chileshe"}}',
    ]);

    $response->assertStatus(303);
    expect($response->headers->getCookies())->toBeEmpty();

    parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
    expect(Cache::get('apple.callback.'.$query['ticket']))->toBe([
        'state' => 'abc',
        'code' => 'code',
        'id_token' => 'token',
        'user' => '{"name":{"firstName":"Chileshe"}}',
    ]);
});

test('registering with apple creates a verified account on the free plan', function () {
    Plan::factory()->create(['slug' => 'free', 'price' => 0, 'is_active' => true]);
    $private = fakeAppleKeys();

    $response = completeAppleSignIn([
        'id_token' => appleWebIdToken($private),
        'user' => '{"name":{"firstName":"Chileshe","lastName":"Mulenga"},"email":"chileshe@example.com"}',
    ], ['intent' => 'register', 'terms' => true]);

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticated();

    $user = User::where('email', 'chileshe@example.com')->firstOrFail();
    expect($user->apple_id)->toBe('apple-web-001')
        ->and($user->name)->toBe('Chileshe Mulenga')
        ->and($user->password)->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->hasActiveSubscription())->toBeTrue();
});

test('signing in with apple links an existing account by email', function () {
    $existing = User::factory()->create(['email' => 'chileshe@example.com']);
    $private = fakeAppleKeys();

    completeAppleSignIn(['id_token' => appleWebIdToken($private)])
        ->assertRedirect(config('fortify.home'));

    $this->assertAuthenticatedAs($existing);
    expect($existing->fresh()->apple_id)->toBe('apple-web-001')
        ->and(User::count())->toBe(1);
});

test('signing in with an unknown apple id sends the user to register and keeps the name for that attempt', function () {
    Plan::factory()->create(['slug' => 'free', 'price' => 0, 'is_active' => true]);
    $private = fakeAppleKeys();

    completeAppleSignIn([
        'id_token' => appleWebIdToken($private),
        'user' => '{"name":{"firstName":"Chileshe","lastName":"Mulenga"}}',
    ])->assertRedirect(route('register'))->assertSessionHas('error');

    $this->assertGuest();
    expect(User::count())->toBe(0);

    // Apple does not send the name again on the second authorisation.
    completeAppleSignIn(['id_token' => appleWebIdToken($private)], ['intent' => 'register', 'terms' => true])
        ->assertRedirect(route('dashboard'));

    expect(User::sole()->name)->toBe('Chileshe Mulenga');
});

test('registering with apple without accepting the terms creates nothing', function () {
    $private = fakeAppleKeys();

    completeAppleSignIn(['id_token' => appleWebIdToken($private)], ['intent' => 'register', 'terms' => false])
        ->assertRedirect(route('register'))
        ->assertSessionHas('error', 'You must agree to the Terms and Conditions to create an account.');

    $this->assertGuest();
    expect(User::count())->toBe(0);
});

test('an unverified apple email neither links nor creates an account', function () {
    $existing = User::factory()->create(['email' => 'chileshe@example.com']);
    $private = fakeAppleKeys();

    completeAppleSignIn(
        ['id_token' => appleWebIdToken($private, ['email_verified' => 'false'])],
        ['intent' => 'register', 'terms' => true],
    )->assertRedirect(route('login'))->assertSessionHas('error');

    $this->assertGuest();
    expect($existing->fresh()->apple_id)->toBeNull();
});

test('apple answers that fail a check are refused', function (array $payload, array $claims) {
    User::factory()->create(['email' => 'chileshe@example.com']);
    $private = fakeAppleKeys();

    completeAppleSignIn(['id_token' => appleWebIdToken($private, $claims), ...$payload])
        ->assertRedirect(route('login'))
        ->assertSessionHas('error');

    $this->assertGuest();
})->with([
    'state from another browser' => [['state' => 'someone-elses-state'], []],
    'replayed nonce' => [[], ['nonce' => 'other-nonce']],
    'token minted for the ios app' => [[], ['aud' => 'com.resonantt.nilo']],
    'expired token' => [[], ['exp' => time() - 3600]],
    'cancelled at apple' => [['error' => 'user_cancelled_authorize', 'id_token' => ''], []],
]);

test('a forged token signed by another key is refused', function () {
    User::factory()->create(['email' => 'chileshe@example.com']);
    fakeAppleKeys();

    $forger = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($forger, $forgedKey);

    completeAppleSignIn(['id_token' => appleWebIdToken($forgedKey)])
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('a ticket can be redeemed only once', function () {
    User::factory()->create(['email' => 'chileshe@example.com']);
    $private = fakeAppleKeys();

    completeAppleSignIn(['id_token' => appleWebIdToken($private)]);
    auth()->logout();

    $this->withSession(['apple_oauth' => ['state' => APPLE_STATE, 'nonce' => APPLE_NONCE, 'intent' => 'login', 'terms' => false]])
        ->get(route('apple.callback', ['ticket' => 'ticket-1']))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('the authorisation code is exchanged with the web redirect uri and the grant kept for revocation', function () {
    $user = User::factory()->create(['email' => 'chileshe@example.com']);
    $private = fakeAppleKeys();

    $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 384]);
    openssl_pkey_export($ec, $signingKey);
    config()->set('services.apple.team_id', 'TEAM123');
    config()->set('services.apple.key_id', 'KEY123');
    config()->set('services.apple.private_key', $signingKey);

    Http::fake(['appleid.apple.com/auth/token' => Http::response(['refresh_token' => 'refresh-xyz'])]);

    completeAppleSignIn(['id_token' => appleWebIdToken($private), 'code' => 'auth-code'])
        ->assertRedirect(config('fortify.home'));

    expect($user->fresh()->apple_refresh_token)->toBe('refresh-xyz');

    Http::assertSent(fn (HttpRequest $request): bool => str_ends_with($request->url(), '/auth/token')
        && $request['client_id'] === APPLE_WEB_CLIENT
        && $request['code'] === 'auth-code'
        && $request['redirect_uri'] === 'https://nilo.test/auth/apple/callback');
});

test('the login page is told whether apple sign-in is offered', function (?string $clientId, bool $offered) {
    config()->set('services.apple.web_client_id', $clientId);

    $this->get(route('login'))
        ->assertInertia(fn ($page) => $page->where('oauth.apple', $offered));
})->with([
    'configured' => ['com.resonantt.nilo.web', true],
    'not configured' => [null, false],
]);
