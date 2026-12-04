<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;

/**
 * What each plan includes, for the in-app paywall.
 *
 * Prices are deliberately left out: in the app they come from the store, in
 * the shopper's own currency, which is what Apple and Google require be shown.
 */
class PlanController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = Plan::query()->publiclyAvailable()->get();

        return response()->json([
            'data' => $plans->map(fn (Plan $plan) => [
                'id' => $plan->id,
                'slug' => $plan->slug,
                'name' => $plan->name,
                'description' => $plan->description,
                'is_popular' => (bool) $plan->is_popular,
                'is_free' => $plan->isFreeTier(),
                'limits' => [
                    'companies' => $plan->max_companies,
                    'invoices' => $plan->max_invoices,
                    'quotations' => $plan->max_quotations,
                    'purchase_orders' => $plan->max_purchase_orders,
                ],
                'features' => array_values((array) ($plan->features ?? [])),
            ])->values(),
        ]);
    }
}
