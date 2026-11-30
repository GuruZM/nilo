<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\Redstone\RedstoneReconciler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Where Redstone reports a payment's outcome.
 *
 * Redstone does not document how its webhooks are signed, so the body is never
 * believed. It only names a payment; the outcome is fetched from Redstone with
 * our own keys and acted on from there. A forged webhook can do nothing but
 * make us check a payment we already hold. If Redstone cannot be asked the
 * request fails with a 500, which makes Redstone try again later.
 */
class RedstoneWebhookController extends Controller
{
    public function __invoke(Request $request, RedstoneReconciler $reconciler): JsonResponse
    {
        $reference = $request->input('data.reference')
            ?? $request->input('reference')
            ?? $request->input('data.payment_reference')
            ?? $request->input('payment_reference');

        abort_unless(is_string($reference) && preg_match('/^[A-Za-z0-9_-]{1,100}$/', $reference) === 1, 400);

        $payment = Payment::query()->where('redstone_reference', $reference)->first();

        if ($payment === null) {
            // A 200 stops Redstone retrying something we will never recognise.
            Log::warning('Redstone webhook for an unknown payment', [
                'reference' => $reference,
                'body' => $request->all(),
            ]);

            return response()->json(['received' => true]);
        }

        $reconciler->reconcileOne($payment);

        return response()->json(['received' => true]);
    }
}
