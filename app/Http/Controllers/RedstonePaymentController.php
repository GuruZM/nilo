<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartRedstoneCheckoutRequest;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CouponService;
use App\Services\Dpo\DpoCharge;
use App\Services\Redstone\RedstoneClient;
use App\Services\Redstone\RedstoneException;
use App\Services\Redstone\RedstoneGuidance;
use App\Services\Redstone\RedstoneReconciler;
use App\Services\SubscriptionActivator;
use App\Support\MobileMoneyNumber;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Checkout through Redstone mobile money.
 *
 * Unlike DPO there is no hosted page. The customer gives their mobile money
 * number, Redstone pushes an approval prompt to the handset, and the status
 * page waits for the answer. Two calls are needed — `init` opens the payment
 * and `pay` sends the prompt — and the outcome is only ever read back from
 * Redstone, never taken from the prompt call's own answer or a webhook body.
 */
class RedstonePaymentController extends Controller
{
    public function __construct(
        private CouponService $coupons,
        private SubscriptionActivator $activator,
        private DpoCharge $charge,
        private RedstoneReconciler $reconciler,
    ) {}

    public function checkout(StartRedstoneCheckoutRequest $request, RedstoneClient $client): RedirectResponse
    {
        abort_unless((bool) config('services.redstone.enabled') && $client->isConfigured(), 404);

        $plan = Plan::findOrFail($request->integer('plan_id'));
        $user = $request->user();

        abort_unless($plan->is_public, 403, 'This plan cannot be purchased.');
        abort_if($plan->isFreeTier(), 403, 'The Free plan does not require a payment.');

        // Everything past this point either rings a phone or spends a coupon,
        // and a customer who double-clicks must not get two of either. Held
        // for longer than both gateway calls can take, so the lock cannot
        // lapse while the prompt is still being sent.
        $lock = Cache::lock("redstone:checkout:{$user->id}", 90);

        try {
            $lock->block(5);
        } catch (LockTimeoutException) {
            return redirect()->route('subscription.payment.status')
                ->with('info', 'Your payment is already being set up. Check your phone for the request.');
        }

        try {
            return $this->startCheckout($request, $client, $plan, $user);
        } finally {
            $lock->release();
        }
    }

    /**
     * The body of a checkout, run under the per-customer lock.
     */
    private function startCheckout(StartRedstoneCheckoutRequest $request, RedstoneClient $client, Plan $plan, User $user): RedirectResponse
    {
        $code = trim((string) $request->input('coupon_code'));
        $coupon = $code === '' ? null : $this->coupons->findRedeemable($plan, $user, $code);
        $discount = $coupon?->discountFor($plan) ?? 0.0;
        $total = round((float) $plan->price - $discount, 2);

        // Nothing to charge for, so no reason to ring anyone's phone.
        if ($total <= 0 && $coupon !== null) {
            $this->activator->activateFree($user, $plan, $coupon, $discount);

            return redirect()->route('dashboard')
                ->with('success', "Coupon {$coupon->code} applied — you are now on the {$plan->name} plan.");
        }

        // Mobile money settles in the customer's own currency, so there is no
        // currency to pick: the plan is priced into Redstone's currency and
        // the rate is frozen onto the payment the way a DPO charge is.
        $charge = $this->charge->resolve($total, $plan->currency_code, $client->currency());

        if ($charge === null) {
            return back()
                ->with('title', 'Mobile money is unavailable')
                ->with('error', "We cannot price this plan in {$client->currency()} right now. Please pay another way.");
        }

        $msisdn = $request->msisdn();
        $open = Payment::query()->openGatewayCheckouts($user)->latest('id')->get();
        $live = $open->first(fn (Payment $payment): bool => $payment->isRedstone() && $payment->redstone_reference !== null);

        // The same purchase asked for twice, to the same phone, is one
        // purchase. The first prompt may still be on the handset and Redstone
        // cannot cancel it, so the customer is sent back to wait for it rather
        // than having the phone ring a second time for the same money.
        if ($live !== null && $this->stillOnThePhone($live) && $live->matchesCheckout($plan, $coupon, $charge) && $live->phone_number === $msisdn) {
            return redirect()->route('subscription.payment.status')
                ->with('info', 'We already sent a payment request to '.MobileMoneyNumber::local($msisdn).'. Approve it on your phone to activate your plan.');
        }

        // Anything else the customer walked away from — an earlier prompt, or
        // a checkout left open at the retired DPO gateway — is closed before a
        // new prompt goes out, so a change of plan or of number cannot leave
        // two live requests that both get approved.
        $open->each(fn (Payment $stale) => $this->reconciler->supersede($stale));

        $payment = DB::transaction(function () use ($user, $plan, $coupon, $discount, $total, $charge, $msisdn): Payment {
            $subscription = Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status' => 'pending_payment',
                'starts_at' => now(),
                'payment_method' => Payment::METHOD_REDSTONE,
            ]);

            $payment = Payment::create([
                'user_id' => $user->id,
                'subscription_id' => $subscription->id,
                'plan_id' => $plan->id,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'amount' => $total,
                'original_amount' => $plan->price,
                'discount_amount' => $discount,
                'currency_code' => $plan->currency_code,
                'charged_amount' => $charge['amount'],
                'charged_currency_code' => $charge['currency'],
                'charged_exchange_rate' => $charge['rate'],
                'charged_rate_fetched_at' => $charge['as_of'],
                'payment_method' => Payment::METHOD_REDSTONE,
                'company_ref' => (string) Str::ulid(),
                'phone_number' => $msisdn,
                'status' => 'pending',
                'gateway_status' => 'pending',
            ]);

            // Claimed now rather than on settlement: a capped coupon must not
            // be handed out twice while the first customer's phone is ringing.
            if ($coupon !== null) {
                $this->coupons->claim($coupon, $user, $plan, $payment);
            }

            return $payment;
        });

        $payment->load(['user', 'plan', 'subscription']);

        $customer = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $msisdn,
        ];

        try {
            $opened = $client->initiate(
                amount: $payment->chargedAmount(),
                narration: "{$plan->name} — {$plan->billing_period} subscription",
                webhookUrl: route('webhooks.redstone'),
                // Redstone insists on one even though no hosted page is used.
                redirectUrl: route('subscription.payment.status'),
                customer: $customer,
            );
        } catch (RedstoneException $exception) {
            Log::error('Redstone init failed', [
                'payment_id' => $payment->id,
                'http_status' => $exception->httpStatus,
                'error' => $exception->getMessage(),
            ]);

            $guidance = RedstoneGuidance::forInitFailure($exception);

            $payment->update([
                'gateway_status' => 'failed',
                'gateway_response' => $exception->response,
                'failure_reason' => 'We could not start your payment with the payment provider. Nothing was charged.',
            ]);

            // The phone never rang, so a single-use coupon must not be burnt
            // by a gateway outage.
            $this->activator->reject($payment);

            return back()->with('title', $guidance->title)->with('error', $guidance->message);
        }

        $payment->update([
            'redstone_reference' => $opened['reference'],
            'gateway_response' => $opened['raw'],
        ]);

        $payment->subscription?->update(['payment_reference' => $opened['reference']]);

        $payment = $this->reconciler->apply(
            $payment,
            $client->payWithMobileMoney($opened['reference'], $payment->chargedAmount(), $msisdn, $customer),
        );

        // A decline is answered at once, so the customer stays on the payment
        // page with their number still filled in and can try again or pay
        // another way, rather than being sent to a status page with nothing
        // left to wait for. What Redstone said decides what they are told.
        if ($payment->status === 'rejected') {
            $guidance = RedstoneGuidance::forPayment($payment);

            return back()
                ->with('title', $guidance?->title ?? 'Payment did not go through')
                ->with('error', $guidance?->message ?? 'The payment did not go through. Nothing was charged.');
        }

        return redirect()->route('subscription.payment.status')->with(...$this->flashFor($payment, $msisdn));
    }

    /**
     * Whether a prompt could still be waiting on the handset. Past the sweep's
     * window the request is as good as dead and is about to be expired anyway.
     */
    private function stillOnThePhone(Payment $payment): bool
    {
        return $payment->created_at->gte(now()->subMinutes((int) config('services.redstone.pending_minutes', 10)));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function flashFor(Payment $payment, string $msisdn): array
    {
        if ($payment->isConfirmed()) {
            return ['success', 'Payment received — your subscription is active.'];
        }

        return ['info', 'We sent a payment request to '.MobileMoneyNumber::local($msisdn).'. Approve it on your phone to activate your plan.'];
    }
}
