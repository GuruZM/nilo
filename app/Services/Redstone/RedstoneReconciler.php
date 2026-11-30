<?php

namespace App\Services\Redstone;

use App\Models\Payment;
use App\Services\CouponService;
use App\Services\SubscriptionActivator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Acts on what Redstone says about a payment.
 *
 * Called from the checkout, the status page, the webhook, the admin's Verify
 * button and the expiry sweep, often with the same news more than once, so
 * every path here is safe to repeat:
 *
 * - Paid is sticky: nothing changes a confirmed payment.
 * - Money that arrives late is honoured: a payment already rejected as failed
 *   or expired still activates its plan if Redstone later reports it paid.
 *   Keeping money without serving the plan is never an option.
 * - Pending changes nothing but the verification stamp.
 */
class RedstoneReconciler
{
    /**
     * How often, at most, a waiting payment is checked with Redstone, however
     * many tabs are polling the status page.
     */
    public const CHECK_INTERVAL_SECONDS = 5;

    public function __construct(
        private RedstoneClient $client,
        private SubscriptionActivator $activator,
        private CouponService $coupons,
    ) {}

    /**
     * Ask Redstone where one payment stands and act on the answer.
     *
     * @throws RedstoneException
     */
    public function reconcileOne(Payment $payment): Payment
    {
        return $this->apply($payment, $this->client->payment($payment->redstone_reference));
    }

    /**
     * The status page's check: asks Redstone at most once per interval while
     * the payment is pending, so a page polling every few seconds settles
     * within seconds of the customer approving without hammering the gateway.
     *
     * Redstone being unreachable leaves the payment pending; the next poll,
     * the webhook or the sweep settles it.
     */
    public function refresh(Payment $payment): Payment
    {
        if (! $payment->isRedstone() || ! $payment->isPending() || $payment->redstone_reference === null) {
            return $payment;
        }

        if (! Cache::add("redstone-check:{$payment->id}", true, self::CHECK_INTERVAL_SECONDS)) {
            return $payment;
        }

        try {
            return $this->reconcileOne($payment);
        } catch (RedstoneException $exception) {
            report($exception);

            return $payment;
        }
    }

    /**
     * Record what Redstone said and act on it, under a row lock so a webhook
     * racing the status page cannot activate the plan twice.
     */
    public function apply(Payment $payment, RedstoneResult $result): Payment
    {
        return DB::transaction(function () use ($payment, $result): Payment {
            $locked = $this->lock($payment);

            $locked->forceFill([
                'verified_at' => now(),
                'gateway_response' => $result->raw,
            ]);

            if ($locked->isConfirmed() || $result->isPending()) {
                $locked->save();

                return $locked;
            }

            if ($result->isPaid()) {
                $locked->forceFill([
                    'gateway_status' => 'paid',
                    'failure_reason' => null,
                    'paid_at' => now(),
                ])->save();

                $this->activator->activate($locked);
                $this->reclaimCoupon($locked);

                return $locked->refresh();
            }

            // A failure only matters to a payment still waiting on the phone.
            // One already rejected — superseded, or expired by the sweep —
            // keeps the reason it was closed with.
            if ($locked->isPending()) {
                $locked->forceFill([
                    'gateway_status' => 'failed',
                    'failure_reason' => $result->failureReason,
                ])->save();

                $this->activator->reject($locked);

                return $locked->refresh();
            }

            $locked->save();

            return $locked;
        });
    }

    /**
     * Give up on a payment nobody finished: a prompt ignored on the phone, a
     * page closed. Only for payments Redstone itself still reports pending,
     * and a late approval is still honoured by {@see apply()}.
     */
    public function expire(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment): Payment {
            $locked = $this->lock($payment);

            if (! $locked->isPending()) {
                return $locked;
            }

            $locked->forceFill([
                'gateway_status' => 'expired',
                'failure_reason' => 'The payment request was not approved in time. Nothing was charged.',
                'verified_at' => now(),
            ])->save();

            $this->activator->reject($locked);

            return $locked->refresh();
        });
    }

    /**
     * Close out a checkout the customer has moved on from, at either gateway.
     *
     * Redstone has no cancel call and DPO is retired, so this only closes the
     * local rows. Late money is still honoured: an old prompt approved after
     * all comes back through {@see apply()}, and a DPO transaction paid late
     * settles through its return URL.
     */
    public function supersede(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment): Payment {
            $locked = $this->lock($payment);

            if (! $locked->isPending()) {
                return $locked;
            }

            $locked->forceFill([
                'gateway_status' => 'cancelled',
                'failure_reason' => 'This payment request was replaced by a newer one.',
            ])->save();

            $this->activator->reject($locked, null, 'Superseded by a new checkout.');

            return $locked->refresh();
        });
    }

    /**
     * A payment rejected as failed or expired handed its coupon claim back.
     * If the money then arrives after all, the discount it was given has to be
     * counted again, or the ledger shows a discount no redemption explains.
     */
    private function reclaimCoupon(Payment $payment): void
    {
        if ($payment->coupon_id === null || $payment->redemption()->exists()) {
            return;
        }

        $payment->loadMissing(['coupon', 'user', 'plan']);

        try {
            $this->coupons->claim($payment->coupon, $payment->user, $payment->plan, $payment);
        } catch (ValidationException $exception) {
            // The coupon ran out while this payment was closed. The customer
            // already paid the discounted price, so the plan still starts;
            // the ledger just cannot count the redemption.
            Log::warning('Could not re-claim the coupon on a late Redstone payment', [
                'payment_id' => $payment->id,
                'coupon_id' => $payment->coupon_id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function lock(Payment $payment): Payment
    {
        return Payment::query()
            ->whereKey($payment->getKey())
            ->lockForUpdate()
            ->with(['plan', 'subscription'])
            ->firstOrFail();
    }
}
