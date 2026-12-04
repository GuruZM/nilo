<?php

use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.revenuecat.secret_key', 'sk_test');
    config()->set('services.revenuecat.webhook_secret', 'Bearer whsec');
    config()->set('services.revenuecat.api_url', 'https://api.revenuecat.com/v1');

    $this->free = Plan::factory()->create(['slug' => 'free', 'price' => 0, 'is_active' => true]);
    $this->pro = Plan::factory()->create(['slug' => 'pro', 'price' => 250, 'is_active' => true, 'is_public' => true]);
});

/** @param  array<string, mixed>  $entitlements */
function fakeSubscriber(array $entitlements, string $store = 'app_store'): void
{
    $subscriptions = [];
    foreach ($entitlements as $entitlement) {
        $subscriptions[$entitlement['product_identifier']] = ['store' => $store];
    }

    Http::fake(['api.revenuecat.com/*' => Http::response(['subscriber' => [
        'entitlements' => $entitlements,
        'subscriptions' => $subscriptions,
    ]])]);
}

function freeUser(): User
{
    $user = User::factory()->create();
    $user->subscribeToFreePlan();

    return $user->refresh();
}

it('moves a buyer onto the plan their entitlement names', function () {
    $user = freeUser();
    fakeSubscriber(['pro' => [
        'expires_date' => now()->addMonth()->toIso8601String(),
        'product_identifier' => 'nilo_pro_monthly',
    ]]);

    $this->withHeaders(apiHeaders($user))->postJson(route('api.v1.billing.sync'))
        ->assertSuccessful()
        ->assertJsonPath('plan.slug', 'pro')
        ->assertJsonPath('payment_method', 'app_store');

    expect($user->fresh()->activePlan()->slug)->toBe('pro');
});

it('renews the same row rather than stacking a new one each period', function () {
    $user = freeUser();
    $entitlement = ['expires_date' => now()->addMonth()->toIso8601String(), 'product_identifier' => 'nilo_pro_monthly'];
    fakeSubscriber(['pro' => $entitlement], 'play_store');

    $headers = apiHeaders($user);
    $this->withHeaders($headers)->postJson(route('api.v1.billing.sync'))->assertSuccessful();
    $this->withHeaders($headers)->postJson(route('api.v1.billing.sync'))->assertSuccessful();

    expect($user->subscriptions()->where('payment_method', 'play_store')->count())->toBe(1);
});

it('falls back to the free plan when the store subscription lapses', function () {
    $user = freeUser();
    fakeSubscriber(['pro' => ['expires_date' => now()->addMonth()->toIso8601String(), 'product_identifier' => 'p']]);
    $this->withHeaders(apiHeaders($user))->postJson(route('api.v1.billing.sync'));

    Http::swap(new Illuminate\Http\Client\Factory);
    fakeSubscriber(['pro' => ['expires_date' => now()->subDay()->toIso8601String(), 'product_identifier' => 'p']]);
    $this->withHeaders(apiHeaders($user))->postJson(route('api.v1.billing.sync'))->assertSuccessful();

    expect($user->fresh()->activePlan()->slug)->toBe('free');
});

it('syncs the subscriber a webhook names, and only with the shared secret', function () {
    $user = freeUser();
    fakeSubscriber(['pro' => ['expires_date' => now()->addYear()->toIso8601String(), 'product_identifier' => 'p']]);

    $this->postJson(route('api.v1.webhooks.revenuecat'), ['event' => ['app_user_id' => (string) $user->id]])
        ->assertUnauthorized();

    expect($user->fresh()->activePlan()->slug)->toBe('free');

    $this->withHeaders(['Authorization' => 'Bearer whsec'])
        ->postJson(route('api.v1.webhooks.revenuecat'), ['event' => [
            'type' => 'INITIAL_PURCHASE',
            'app_user_id' => '$RCAnonymousID:abc',
            'aliases' => ['$RCAnonymousID:abc', (string) $user->id],
        ]])
        ->assertSuccessful();

    expect($user->fresh()->activePlan()->slug)->toBe('pro');
});

it('lists public plans for the paywall without prices', function () {
    $user = freeUser();

    $response = $this->withHeaders(apiHeaders($user))->getJson(route('api.v1.plans.index'))->assertSuccessful();

    expect(collect($response->json('data'))->pluck('slug'))->toContain('pro')
        ->and($response->json('data.0'))->not->toHaveKey('price');
});

it('leaves store-billed subscriptions out of payment reminders', function () {
    $user = freeUser();
    fakeSubscriber(['pro' => ['expires_date' => now()->addDay()->toIso8601String(), 'product_identifier' => 'p']]);
    $this->withHeaders(apiHeaders($user))->postJson(route('api.v1.billing.sync'));

    Illuminate\Support\Facades\Notification::fake();
    app(App\Services\SubscriptionDunning::class)->run();

    Illuminate\Support\Facades\Notification::assertNothingSentTo($user);
});
