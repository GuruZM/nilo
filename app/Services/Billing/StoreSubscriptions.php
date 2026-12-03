<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Mirrors App Store and Google Play subscriptions into Nilo's own table.
 *
 * RevenueCat holds the receipts; this reads a subscriber's entitlements from it
 * and keeps one store-billed subscription row per user in step. It is a pull,
 * not an event replay: the webhook and the app's "I just bought something"
 * call both land here, so a missed or out-of-order event cannot leave the
 * account on the wrong plan.
 *
 * The free row created at registration is left alone. The latest active row
 * wins in {@see User::activeSubscription()}, so a purchase takes over from it,
 * and when the store subscription lapses the account falls back to it.
 */
class StoreSubscriptions
{
    /** The payment_method values that mean "billed by an app store". */
    public const METHODS = ['app_store', 'play_store'];

    public function configured(): bool
    {
        return filled(config('services.revenuecat.secret_key'));
    }

    /**
     * Bring the user's store subscription in line with RevenueCat.
     *
     * @return bool false when RevenueCat could not be read, so nothing changed
     */
    public function sync(User $user): bool
    {
        if (! $this->configured()) {
            return false;
        }

        $response = rescue(fn () => Http::withToken((string) config('services.revenuecat.secret_key'))
            ->acceptJson()
            ->timeout(10)
            ->get(rtrim((string) config('services.revenuecat.api_url'), '/').'/subscribers/'.rawurlencode((string) $user->id)),
            report: false);

        if (! $response?->successful()) {
            Log::warning('RevenueCat subscriber lookup failed', [
                'user_id' => $user->id,
                'status' => $response?->status(),
            ]);

            return false;
        }

        $this->apply($user, (array) $response->json('subscriber', []));

        return true;
    }

    /**
     * @param  array<string, mixed>  $subscriber  RevenueCat's subscriber object
     */
    public function apply(User $user, array $subscriber): ?Subscription
    {
        $grant = $this->bestGrant($subscriber);

        $current = $user->subscriptions()
            ->whereIn('payment_method', self::METHODS)
            ->latest('id')
            ->first();

        if (! $grant) {
            if ($current && $current->status === 'active') {
                $current->update(['status' => 'expired']);
            }

            return null;
        }

        $attributes = [
            'plan_id' => $grant['plan']->id,
            'status' => 'active',
            'ends_at' => $grant['expires_at'],
            'cancelled_at' => null,
            'payment_method' => $grant['store'],
            'payment_reference' => $grant['product'],
            'reminder_stage' => null,
            'reminder_sent_at' => null,
        ];

        if ($current && $current->status === 'active' && $current->plan_id === $grant['plan']->id) {
            $current->update($attributes);

            return $current;
        }

        if ($current && $current->status === 'active') {
            $current->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        }

        return Subscription::create([
            ...$attributes,
            'user_id' => $user->id,
            'starts_at' => now(),
        ]);
    }

    /**
     * The most valuable live entitlement that names a Nilo plan.
     *
     * @param  array<string, mixed>  $subscriber
     * @return array{plan: Plan, expires_at: ?Carbon, product: string, store: string}|null
     */
    private function bestGrant(array $subscriber): ?array
    {
        $best = null;

        foreach ((array) ($subscriber['entitlements'] ?? []) as $slug => $entitlement) {
            $expiresAt = filled($entitlement['expires_date'] ?? null)
                ? Carbon::parse($entitlement['expires_date'])
                : null;

            if ($expiresAt?->isPast()) {
                continue;
            }

            $plan = Plan::query()->where('slug', $slug)->where('is_active', true)->first();

            if (! $plan || ($best && (float) $best['plan']->price >= (float) $plan->price)) {
                continue;
            }

            $product = (string) ($entitlement['product_identifier'] ?? '');
            $store = $subscriber['subscriptions'][$product]['store'] ?? 'app_store';

            $best = [
                'plan' => $plan,
                'expires_at' => $expiresAt,
                'product' => $product,
                'store' => $store === 'play_store' ? 'play_store' : 'app_store',
            ];
        }

        return $best;
    }
}
