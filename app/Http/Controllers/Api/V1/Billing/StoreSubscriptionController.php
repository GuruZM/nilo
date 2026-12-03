<?php

namespace App\Http\Controllers\Api\V1\Billing;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Billing\StoreSubscriptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreSubscriptionController extends Controller
{
    /**
     * Called by the app right after a purchase or restore, so the plan applies
     * at once rather than whenever the webhook arrives.
     */
    public function sync(Request $request, StoreSubscriptions $store): JsonResponse
    {
        if (! $store->sync($request->user())) {
            return response()->json([
                'message' => 'Could not confirm the purchase yet. Please try again in a moment.',
                'error' => 'store_sync_failed',
            ], 503);
        }

        $user = $request->user()->fresh();
        $subscription = $user->activeSubscription;

        return response()->json([
            'plan' => $subscription?->plan ? [
                'id' => $subscription->plan->id,
                'name' => $subscription->plan->name,
                'slug' => $subscription->plan->slug,
            ] : null,
            'status' => $subscription?->status,
            'ends_at' => $subscription?->ends_at?->toIso8601String(),
            'payment_method' => $subscription?->payment_method,
        ]);
    }

    /**
     * RevenueCat's webhook. Every event is treated as "something changed for
     * this subscriber", and the subscriber is re-read rather than trusting the
     * event's own payload.
     */
    public function webhook(Request $request, StoreSubscriptions $store): JsonResponse
    {
        $secret = (string) config('services.revenuecat.webhook_secret');

        if ($secret === '' || ! hash_equals($secret, (string) $request->header('Authorization'))) {
            return response()->json(['message' => 'Unauthorised.'], 401);
        }

        $event = (array) $request->input('event', []);

        $ids = array_filter([
            $event['app_user_id'] ?? null,
            $event['original_app_user_id'] ?? null,
            ...((array) ($event['aliases'] ?? [])),
        ], fn ($id) => is_string($id) && ctype_digit($id));

        $user = $ids === [] ? null : User::query()->whereIn('id', array_values($ids))->first();

        if ($user) {
            $store->sync($user);
        }

        return response()->json(['ok' => true]);
    }
}
