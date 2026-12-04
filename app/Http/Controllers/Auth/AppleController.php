<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AppleAccountLinker;
use App\Services\Auth\AppleIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign in with Apple on the website.
 *
 * Apple returns by POSTing a form cross-site, and the session cookie is
 * SameSite=Lax, so that POST arrives without the session that holds the state
 * and nonce. {@see receive()} therefore runs outside the `web` stack (a session
 * started there would overwrite the browser's real one), parks Apple's answer
 * under a one-time ticket, and bounces to {@see callback()} as a top-level GET,
 * where the session is back and the state check binds the answer to the
 * browser that started the flow.
 */
class AppleController extends Controller
{
    private const FAILED = 'Unable to sign in with Apple. Please try again.';

    public function __construct(
        private AppleIdentity $apple,
        private AppleAccountLinker $accounts,
    ) {}

    /**
     * Redirect the user to Apple's sign-in page.
     */
    public function redirect(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        $state = Str::random(40);
        $nonce = Str::random(40);

        $request->session()->put('apple_oauth', [
            'state' => $state,
            'nonce' => $nonce,
            'intent' => $request->query('intent') === 'register' ? 'register' : 'login',
            'terms' => $request->query('terms') === '1',
        ]);

        $query = http_build_query([
            'client_id' => config('services.apple.web_client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code id_token',
            'response_mode' => 'form_post',
            'scope' => 'name email',
            'state' => $state,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect()->away(config('services.apple.authorize_url').'?'.$query);
    }

    /**
     * Take Apple's form post and hand it on to {@see callback()}.
     */
    public function receive(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        $ticket = Str::random(40);

        $payload = collect($request->only(['state', 'code', 'id_token', 'user', 'error']))
            ->filter(fn (mixed $value): bool => is_string($value) && strlen($value) <= 8192)
            ->all();

        Cache::put("apple.callback.{$ticket}", $payload, now()->addMinutes(5));

        return redirect()->route('apple.callback', ['ticket' => $ticket], 303);
    }

    /**
     * Finish signing in, now that the session is available again.
     */
    public function callback(Request $request): RedirectResponse
    {
        abort_unless(self::enabled(), 404);

        $flow = $request->session()->pull('apple_oauth');
        $ticket = $request->query('ticket');
        $payload = is_string($ticket) ? Cache::pull("apple.callback.{$ticket}") : null;

        if (! is_array($flow) || ! is_array($payload) || ! hash_equals($flow['state'], $payload['state'] ?? '')) {
            return $this->fail(self::FAILED);
        }

        if (filled($payload['error'] ?? null)) {
            return $this->fail($payload['error'] === 'user_cancelled_authorize'
                ? 'Apple sign-in was cancelled.'
                : self::FAILED);
        }

        try {
            $claims = $this->apple->verify($payload['id_token'] ?? '');
        } catch (ValidationException) {
            return $this->fail(self::FAILED);
        }

        if (($claims['aud'] ?? null) !== config('services.apple.web_client_id')
            || ! hash_equals($flow['nonce'], (string) ($claims['nonce'] ?? ''))) {
            return $this->fail(self::FAILED);
        }

        $appleId = (string) $claims['sub'];

        $email = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)
            ? ($claims['email'] ?? null)
            : null;

        $name = $this->nameFrom($payload['user'] ?? null) ?? $this->pendingName($request, $appleId);

        $user = $this->accounts->find($appleId, $email);
        $isNew = false;

        if (! $user) {
            if (! $email) {
                return $this->fail('Apple did not share an email address. Please sign up with email instead.');
            }

            if ($flow['intent'] !== 'register' || ! $flow['terms']) {
                // Apple sends the name only on the first authorisation, so keep
                // it for the register attempt that is about to follow.
                if ($name) {
                    $request->session()->put('apple_oauth_name', ['sub' => $appleId, 'name' => $name]);
                }

                return redirect()->route('register')->with('error', $flow['intent'] !== 'register'
                    ? 'No account found for that Apple ID. Please sign up first.'
                    : 'You must agree to the Terms and Conditions to create an account.');
            }

            $user = $this->accounts->create($appleId, $email, $name);
            $isNew = true;
        }

        if (filled($payload['code'] ?? null)) {
            $refreshToken = $this->apple->exchange($payload['code'], (string) $claims['aud'], self::redirectUri());

            if ($refreshToken) {
                $user->forceFill(['apple_refresh_token' => $refreshToken])->save();
            }
        }

        Auth::login($user);

        if ($isNew) {
            return redirect()->route('dashboard')
                ->with('success', 'Welcome to '.config('app.name').'! Your account is ready.');
        }

        return redirect()->intended(config('fortify.home'));
    }

    /**
     * Whether the web flow is configured; drives the button too.
     */
    public static function enabled(): bool
    {
        return filled(config('services.apple.web_client_id'));
    }

    private static function redirectUri(): string
    {
        return config('services.apple.redirect') ?: route('apple.callback.receive');
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->with('error', $message);
    }

    /**
     * The full name from Apple's `user` field, a JSON object Apple posts only
     * the first time someone authorises the app.
     */
    private function nameFrom(?string $user): ?string
    {
        $name = json_decode((string) $user, true)['name'] ?? null;

        if (! is_array($name)) {
            return null;
        }

        $full = trim(implode(' ', array_filter([
            is_string($name['firstName'] ?? null) ? $name['firstName'] : null,
            is_string($name['lastName'] ?? null) ? $name['lastName'] : null,
        ])));

        return $full !== '' ? Str::limit($full, 255, '') : null;
    }

    /**
     * A name kept from an earlier attempt by the same Apple ID that was sent to
     * register first.
     */
    private function pendingName(Request $request, string $appleId): ?string
    {
        $pending = $request->session()->pull('apple_oauth_name');

        return is_array($pending) && ($pending['sub'] ?? null) === $appleId ? $pending['name'] : null;
    }
}
