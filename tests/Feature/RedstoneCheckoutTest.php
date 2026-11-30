<?php

use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Redstone\RedstoneException;
use App\Services\Redstone\RedstoneReconciler;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(function () {
    Sleep::fake();
    config([
        'services.redstone.enabled' => true,
        'services.redstone.secret_key' => 'redSec_test_secret',
        'services.redstone.public_key' => 'redPub_test_public',
        'services.redstone.country' => 'ZM',
        'services.redstone.currency' => 'ZMW',
        'services.redstone.pending_minutes' => 10,
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 */
function startRedstoneCheckout(TestCase $test, User $user, Plan $plan, array $overrides = []): TestResponse
{
    return $test->actingAs($user)
        ->from('/subscription/payment/'.$plan->id)
        ->post('/subscription/payment/redstone', [
            'plan_id' => $plan->id,
            'msisdn' => '0971234567',
            ...$overrides,
        ]);
}

it('opens the payment, rings the phone and parks the customer on the status page', function () {
    fakeRedstonePrompt();
    $user = User::factory()->create(['name' => 'Mwila Banda', 'email' => 'mwila@example.com']);
    $plan = dpoPlan();

    startRedstoneCheckout($this, $user, $plan, ['msisdn' => '097 123 4567'])
        ->assertRedirect(route('subscription.payment.status'))
        ->assertSessionHas('info', fn (string $info): bool => str_contains($info, '0971234567'));

    $payment = Payment::sole();

    expect($payment->payment_method)->toBe('redstone')
        ->and($payment->status)->toBe('pending')
        ->and($payment->gateway_status)->toBe('pending')
        ->and($payment->redstone_reference)->toBe(REDSTONE_REF)
        ->and($payment->phone_number)->toBe('260971234567')
        ->and((float) $payment->charged_amount)->toBe(100000.0)
        ->and($payment->charged_currency_code)->toBe('ZMW')
        ->and($payment->company_ref)->not->toBeEmpty();

    $this->assertDatabaseHas('subscriptions', [
        'plan_id' => $plan->id,
        'status' => 'pending_payment',
        'payment_method' => 'redstone',
        'payment_reference' => REDSTONE_REF,
    ]);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'v1/payment/init')
        && $request->hasHeader('secret-key', 'redSec_test_secret')
        && $request->hasHeader('public-key', 'redPub_test_public')
        && $request['amount'] === 100000
        && $request['currency'] === 'ZMW'
        && $request['country'] === 'ZM'
        && $request['method'] === 'mobilemoney'
        && $request['customer_first_name'] === 'Mwila'
        && $request['customer_last_name'] === 'Banda'
        && $request['email'] === 'mwila@example.com'
        && $request['phone_number'] === '260971234567'
        && $request['webhook_url'] === route('webhooks.redstone'));

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'v1/payment/pay/'.REDSTONE_REF)
        && $request['method'] === 'mobilemoney'
        && $request['account_number'] === '260971234567'
        && $request['amount'] === 100000);
});

it('accepts an international number with spaces and a plus', function () {
    fakeRedstonePrompt();

    startRedstoneCheckout($this, dpoBuyer(), dpoPlan(), ['msisdn' => '+260 97-123 4567']);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'pay/'.REDSTONE_REF)
        && $request['account_number'] === '260971234567');
});

/**
 * A malformed number still reaches the network and costs the customer a try
 * before it fails, with no useful reason — so it is turned back here.
 */
it('rejects a malformed number before anything reaches Redstone', function (string $msisdn) {
    fakeRedstone([]);
    $plan = dpoPlan();

    startRedstoneCheckout($this, dpoBuyer(), $plan, ['msisdn' => $msisdn])->assertSessionHasErrors('msisdn');

    expect(Payment::count())->toBe(0)
        ->and(Subscription::count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'a digit short' => '26097123456',
    'a digit over' => '09712345678',
    'not a number' => 'call me',
]);

it('rejects the payment and hands the coupon back when Redstone declines the prompt', function () {
    fakeRedstone([
        'init' => redstoneOpened(),
        'pay/'.REDSTONE_REF => Http::response(['status' => 'error', 'code' => 400, 'data' => ['failure_reason' => 'INSUFFICIENT_FUNDS']], 400),
    ]);
    $plan = dpoPlan();
    $coupon = Coupon::factory()->percentage(20)->create();

    startRedstoneCheckout($this, dpoBuyer(), $plan, ['coupon_code' => $coupon->code])
        ->assertRedirect('/subscription/payment/'.$plan->id)
        ->assertSessionHas('title', 'Not enough balance')
        ->assertSessionHas('error', 'Your mobile money account on 0971234567 does not have ZMW 80,000.00. Top up or use another number, then tap Pay again. Nothing was charged.');

    $payment = Payment::sole();

    expect($payment->status)->toBe('rejected')
        ->and($payment->gateway_status)->toBe('failed')
        ->and($payment->failure_reason)->toBe('There was not enough money in that mobile money account.')
        ->and($payment->subscription->status)->toBe('cancelled')
        ->and(CouponRedemption::count())->toBe(0)
        ->and($coupon->fresh()->redemptions_count)->toBe(0);
});

/**
 * No idempotency key is documented, so the prompt call is never retried, and
 * an unknown outcome is not a failure: the phone may already be ringing.
 */
it('keeps the payment pending when the prompt call drops', function () {
    Exceptions::fake();
    fakeRedstone(['init' => redstoneOpened(), 'pay/'.REDSTONE_REF => Http::failedConnection()]);

    startRedstoneCheckout($this, dpoBuyer(), dpoPlan())->assertRedirect(route('subscription.payment.status'));

    expect(Payment::sole()->status)->toBe('pending');
    Exceptions::assertReported(RedstoneException::class);
});

it('unwinds the checkout when Redstone cannot open the payment', function () {
    fakeRedstone(['init' => Http::response(['status' => 'error', 'code' => 401, 'message' => 'Access denied'], 401)]);
    $plan = dpoPlan();
    $coupon = Coupon::factory()->percentage(20)->create();

    startRedstoneCheckout($this, dpoBuyer(), $plan, ['coupon_code' => $coupon->code])
        ->assertRedirect('/subscription/payment/'.$plan->id)
        ->assertSessionHas('title', 'Mobile money is unavailable')
        ->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'Pay another way') && ! str_contains($error, 'Access denied'));

    $payment = Payment::sole();

    expect($payment->status)->toBe('rejected')
        ->and($payment->gateway_status)->toBe('failed')
        ->and($payment->redstone_reference)->toBeNull()
        ->and($payment->subscription->status)->toBe('cancelled')
        ->and(CouponRedemption::count())->toBe(0)
        ->and($coupon->fresh()->redemptions_count)->toBe(0);

    Http::assertSentCount(1);
});

/**
 * How Redstone refused decides what the customer is told: a network problem
 * is worth retrying in a minute, an outage in a few, and a refusal is not.
 */
it('tells the customer what to do when Redstone will not open the payment', function (mixed $reply, string $title, string $advice) {
    Exceptions::fake();
    fakeRedstone(['init' => $reply]);
    $plan = dpoPlan();

    startRedstoneCheckout($this, dpoBuyer(), $plan)
        ->assertRedirect('/subscription/payment/'.$plan->id)
        ->assertSessionHas('title', $title)
        ->assertSessionHas('error', fn (string $error): bool => str_contains($error, $advice) && str_ends_with($error, 'Nothing was charged.'));

    expect(Payment::sole()->status)->toBe('rejected');
})->with([
    'unreachable' => fn () => [Http::failedConnection(), 'Could not reach mobile money', 'Wait a minute and try again'],
    'down' => fn () => [Http::response(['status' => 'error', 'message' => 'Bad gateway'], 502), 'Mobile money is having trouble', 'Try again in a few minutes'],
    'refused' => fn () => [Http::response(['status' => 'error', 'message' => 'Validation failed'], 400), 'Could not start the payment', 'before anything reached your phone'],
]);

it('does not touch Redstone when a coupon covers the plan in full', function () {
    fakeRedstone([]);
    $plan = dpoPlan();
    $coupon = Coupon::factory()->percentage(100)->create();

    startRedstoneCheckout($this, dpoBuyer(), $plan, ['coupon_code' => $coupon->code])
        ->assertRedirect(route('dashboard'));

    expect(Subscription::where('status', 'active')->count())->toBe(1)
        ->and(Payment::count())->toBe(1);
    Http::assertNothingSent();
});

it('refuses the payment rather than assume parity when the plan cannot be priced in the gateway currency', function () {
    fakeRedstone([]);
    $plan = dpoPlan(['currency_code' => 'USD', 'price' => 50]);

    startRedstoneCheckout($this, dpoBuyer(), $plan)
        ->assertRedirect('/subscription/payment/'.$plan->id)
        ->assertSessionHas('error', fn (string $error): bool => str_contains($error, 'cannot price'));

    expect(Payment::count())->toBe(0);
    Http::assertNothingSent();
});

it('offers mobile money on the payment page, priced in the gateway currency', function () {
    $plan = dpoPlan();

    $this->actingAs(dpoBuyer())
        ->get('/subscription/payment/'.$plan->id)
        ->assertInertia(fn ($page) => $page
            ->component('subscription/payment')
            ->where('redstoneEnabled', true)
            ->missing('dpoEnabled')
            ->where('currency', 'ZMW')
            ->where('currencies', ['ZMW'])
            ->where('charge.amount', 100000)
            ->where('charge.currency', 'ZMW'));
});

/**
 * Switched on before its keys are pasted in, the gateway would take the number
 * and then be refused by Redstone with a 401. Better not to offer it at all.
 */
it('hides mobile money and refuses the checkout while the keys are missing', function () {
    config(['services.redstone.secret_key' => '', 'services.redstone.public_key' => '']);
    fakeRedstone([]);
    $plan = dpoPlan();
    $user = dpoBuyer();

    $this->actingAs($user)
        ->get('/subscription/payment/'.$plan->id)
        ->assertInertia(fn ($page) => $page->where('redstoneEnabled', false));

    startRedstoneCheckout($this, $user, $plan)->assertNotFound();

    expect(Payment::count())->toBe(0);
    Http::assertNothingSent();
});

/**
 * The page polls every few seconds while the prompt is out. Each poll asks
 * Redstone, but at most once per interval however many tabs are open, so the
 * plan activates within seconds of the approval without hammering the gateway.
 */
it('settles through the status page as soon as Redstone reports success, asking at most every five seconds', function () {
    fakeRedstone([
        'init' => redstoneOpened(),
        'pay/'.REDSTONE_REF => redstonePrompted(),
        REDSTONE_REF => Http::sequence()
            ->pushResponse(redstoneStatus('pending'))
            ->pushResponse(redstoneStatus('successful')),
    ]);
    $user = dpoBuyer();
    startRedstoneCheckout($this, $user, dpoPlan());
    $payment = Payment::sole();

    $this->actingAs($user)->get('/subscription/payment-status')->assertOk();
    $this->actingAs($user)->get('/subscription/payment-status')->assertOk();

    expect($payment->refresh()->status)->toBe('pending');

    $this->travel(5)->seconds();

    $this->actingAs($user)
        ->get('/subscription/payment-status')
        ->assertInertia(fn ($page) => $page
            ->component('subscription/payment-status')
            ->where('payment.status', 'confirmed')
            ->where('payment.gateway_status', 'paid')
            ->missing('payment.gateway_response'));

    $payment->refresh();

    expect($payment->paid_at)->not->toBeNull()
        ->and($payment->subscription->status)->toBe('active');
    Http::assertSentCount(4);
});

/**
 * A prompt that fails on the phone is only known from the status read, which
 * names the code and the network. The page and its toast say what went wrong
 * and what to do, in that network's name, for that number and amount.
 */
it('guides the customer from what Redstone reports when the prompt fails on the phone', function (string $code, string $operator, string $title, string $message) {
    fakeRedstone([REDSTONE_REF => redstoneReply(['reference' => REDSTONE_REF, 'status' => 'failed', 'reason_for_failure' => $code, 'operator' => $operator])]);
    $user = dpoBuyer();
    pendingRedstonePayment($user, dpoPlan());

    $this->actingAs($user)
        ->get('/subscription/payment-status')
        ->assertInertia(fn ($page) => $page
            ->where('payment.gateway_status', 'failed')
            ->where('guidance.title', $title)
            ->where('guidance.message', $message.' Nothing was charged.'));
})->with([
    'not enough money' => ['INSUFFICIENT_FUNDS', 'MTNZambia', 'Not enough balance', 'Your MTN MoMo account on 0971234567 does not have ZMW 100,000.00. Top up or use another number, then tap Pay again.'],
    'wrong PIN' => ['INVALID_PIN', 'Airtel', 'Wrong PIN', 'The PIN entered for 0971234567 was wrong. Tap Pay again and enter your Airtel Money PIN when the request pops up.'],
    'not approved' => ['ABANDONED_TRANSACTION', 'Airtel', 'Request not approved in time', 'The request to 0971234567 was not approved in time. Keep your phone nearby, tap Pay again and enter your PIN when it pops up.'],
    'declined' => ['DECLINED_TRANSACTION', 'Airtel', 'Payment declined', 'Airtel Money declined the payment from 0971234567. Check that the account can make payments, or use another number.'],
    'bad number' => ['INVALID_NUMBER_FORMAT', 'MTNZambia', 'Number not recognised', 'MTN MoMo did not recognise 0971234567. Check the number and try again.'],
    'over the limit' => ['TRANSACTION_LIMIT_EXCEEDED', 'Airtel', 'Over your account limit', 'ZMW 100,000.00 is over the limit on 0971234567. Use another number, or ask Airtel Money to raise your limit.'],
    'no wallet' => ['ACCOUNT_NOT_FOUND', 'Airtel', 'No mobile money account', '0971234567 is not registered for mobile money. Use a number with Airtel Money or MTN MoMo.'],
    'locked' => ['ACCOUNT_BLOCKED', 'Zamtel', 'Account locked', 'The Zamtel Kwacha account on 0971234567 is locked or suspended. Contact Zamtel Kwacha to unlock it, or use another number.'],
    'network timeout' => ['PROVIDER_TIMEOUT', 'Airtel', 'Network did not respond', 'Airtel Money did not answer in time. Wait a minute, then try again.'],
    'misspelt code' => ['TRNASACTION_FAILED', 'Lipila', 'Payment did not go through', 'Mobile money could not take the payment from 0971234567. Check the number and your balance, then try again, or pay another way.'],
    'no code' => ['', 'Airtel', 'Payment did not go through', 'Airtel Money could not take the payment from 0971234567. Check the number and your balance, then try again, or pay another way.'],
]);

it('guides a customer whose request timed out, and stays quiet about one they replaced or are still answering', function () {
    $user = dpoBuyer();
    $payment = pendingRedstonePayment($user, dpoPlan());
    Cache::add("redstone-check:{$payment->id}", true, 60);

    $this->actingAs($user)->get('/subscription/payment-status')
        ->assertInertia(fn ($page) => $page->where('guidance', null));

    app(RedstoneReconciler::class)->expire($payment);

    $this->actingAs($user)->get('/subscription/payment-status')
        ->assertInertia(fn ($page) => $page
            ->where('guidance.title', 'Request timed out')
            ->where('guidance.message', fn (string $message): bool => str_contains($message, '0971234567')));

    $payment->forceFill(['gateway_status' => 'cancelled'])->save();

    $this->actingAs($user)->get('/subscription/payment-status')
        ->assertInertia(fn ($page) => $page->where('guidance', null));
});

/**
 * Redstone has no cancel call, so the first prompt may still be on the phone.
 * The same purchase asked for twice is one purchase: the customer is sent back
 * to wait for it rather than having the phone ring again for the same money.
 */
it('does not ring the phone twice for the same checkout', function () {
    fakeRedstonePrompt();
    $user = dpoBuyer();
    $plan = dpoPlan();

    startRedstoneCheckout($this, $user, $plan);
    startRedstoneCheckout($this, $user, $plan)
        ->assertRedirect(route('subscription.payment.status'))
        ->assertSessionHas('info', fn (string $info): bool => str_contains($info, 'already sent'));

    expect(Payment::count())->toBe(1)
        ->and(Subscription::count())->toBe(1);
    Http::assertSentCount(2);
});

it('closes the earlier request when the customer switches plan', function () {
    fakeRedstone([
        'init' => Http::sequence()
            ->pushResponse(redstoneOpened())
            ->pushResponse(redstoneOpened('PY_RD_premium')),
        'pay/*' => redstonePrompted(),
    ]);
    $user = dpoBuyer();
    $standard = dpoPlan();
    $premium = dpoPlan(['slug' => 'premium', 'name' => 'Premium', 'price' => 200000]);

    startRedstoneCheckout($this, $user, $standard);
    $first = Payment::sole();

    startRedstoneCheckout($this, $user, $premium)->assertRedirect(route('subscription.payment.status'));

    $first->refresh();

    expect($first->status)->toBe('rejected')
        ->and($first->gateway_status)->toBe('cancelled')
        ->and($first->subscription->status)->toBe('cancelled')
        ->and(Payment::count())->toBe(2)
        ->and(Payment::latest('id')->first()->plan_id)->toBe($premium->id);
});

/**
 * DPO was the gateway before Redstone. A customer who abandoned its hosted page
 * still has a pending payment and a pending subscription on file, which must
 * not be left live alongside the prompt that replaces them.
 */
it('closes a checkout left open at the retired DPO gateway before ringing the phone', function () {
    fakeRedstonePrompt();
    $user = dpoBuyer();
    $plan = dpoPlan();
    $stale = pendingDpoPayment($user, $plan);

    startRedstoneCheckout($this, $user, $plan)->assertRedirect(route('subscription.payment.status'));

    $stale->refresh();
    $prompt = Payment::latest('id')->first();

    expect($stale->status)->toBe('rejected')
        ->and($stale->gateway_status)->toBe('cancelled')
        ->and($stale->admin_notes)->toBe('Superseded by a new checkout.')
        ->and($stale->subscription->status)->toBe('cancelled')
        ->and(Payment::count())->toBe(2)
        ->and($prompt->payment_method)->toBe(Payment::METHOD_REDSTONE)
        ->and($prompt->status)->toBe('pending');

    // Init and the prompt, and nothing to DPO.
    Http::assertSentCount(2);
});

it('activates the plan when Redstone confirms a webhook', function () {
    $payment = pendingRedstonePayment(dpoBuyer(), dpoPlan());
    fakeRedstone([REDSTONE_REF => redstoneStatus('successful')]);

    $this->postJson('/webhooks/redstone', ['data' => ['reference' => REDSTONE_REF]])->assertOk();

    $payment->refresh();

    expect($payment->status)->toBe('confirmed')
        ->and($payment->gateway_status)->toBe('paid')
        ->and($payment->paid_at)->not->toBeNull()
        ->and($payment->subscription->status)->toBe('active');
});

it('ignores the outcome a webhook claims and uses what Redstone reports', function () {
    $payment = pendingRedstonePayment(dpoBuyer(), dpoPlan());
    fakeRedstone([REDSTONE_REF => redstoneStatus('pending')]);

    $this->postJson('/webhooks/redstone', ['reference' => REDSTONE_REF, 'status' => 'successful'])->assertOk();

    expect($payment->refresh()->status)->toBe('pending');
});

it('answers 200 without calling Redstone for an unknown reference', function () {
    fakeRedstone([]);

    $this->postJson('/webhooks/redstone', ['reference' => 'PY_RD_unknown'])->assertOk();

    Http::assertNothingSent();
});

it('answers a webhook with 500 when Redstone cannot be asked, so it retries', function () {
    $payment = pendingRedstonePayment(dpoBuyer(), dpoPlan());
    fakeRedstone([REDSTONE_REF => Http::failedConnection()]);

    $this->postJson('/webhooks/redstone', ['reference' => REDSTONE_REF])->assertServerError();

    expect($payment->refresh()->status)->toBe('pending');
});

/**
 * Money that arrives after the payment was closed is still money. The plan
 * starts, and the coupon the rejection handed back is counted again.
 */
it('honours a late success even after the payment had failed', function () {
    fakeRedstone([
        'init' => redstoneOpened(),
        'pay/'.REDSTONE_REF => Http::response(['status' => 'error', 'code' => 400, 'data' => ['failure_reason' => 'PROVIDER_TIMEOUT']], 400),
        REDSTONE_REF => redstoneStatus('successful'),
    ]);
    $plan = dpoPlan();
    $coupon = Coupon::factory()->percentage(20)->create();
    startRedstoneCheckout($this, dpoBuyer(), $plan, ['coupon_code' => $coupon->code]);

    expect(Payment::sole()->status)->toBe('rejected')
        ->and($coupon->fresh()->redemptions_count)->toBe(0);

    $this->postJson('/webhooks/redstone', ['reference' => REDSTONE_REF])->assertOk();

    $payment = Payment::sole();

    expect($payment->status)->toBe('confirmed')
        ->and($payment->gateway_status)->toBe('paid')
        ->and($payment->failure_reason)->toBeNull()
        ->and($payment->subscription->status)->toBe('active')
        ->and(CouponRedemption::count())->toBe(1)
        ->and($coupon->fresh()->redemptions_count)->toBe(1);
});

it('expires a payment Redstone still reports pending and releases its coupon', function () {
    $user = dpoBuyer();
    $plan = dpoPlan();
    $coupon = Coupon::factory()->percentage(20)->create(['redemptions_count' => 1]);
    $payment = pendingRedstonePayment($user, $plan, $coupon);

    CouponRedemption::create([
        'coupon_id' => $coupon->id,
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'payment_id' => $payment->id,
        'discount_amount' => 20000,
        'currency_code' => 'ZMW',
    ]);

    fakeRedstone([REDSTONE_REF => redstoneStatus('pending')]);

    $this->travel(11)->minutes();
    $this->artisan('redstone:expire-pending')->assertSuccessful();

    $payment->refresh();

    expect($payment->status)->toBe('rejected')
        ->and($payment->gateway_status)->toBe('expired')
        ->and($payment->failure_reason)->toContain('not approved in time')
        ->and($payment->subscription->status)->toBe('cancelled')
        ->and($coupon->fresh()->redemptions_count)->toBe(0)
        ->and(CouponRedemption::count())->toBe(0);
});

it('settles a payment the sweep finds paid meanwhile', function () {
    $payment = pendingRedstonePayment(dpoBuyer(), dpoPlan());
    fakeRedstone([REDSTONE_REF => redstoneStatus('successful')]);

    $this->travel(11)->minutes();
    $this->artisan('redstone:expire-pending')->assertSuccessful();

    $payment->refresh();

    expect($payment->status)->toBe('confirmed')
        ->and($payment->gateway_status)->toBe('paid')
        ->and($payment->subscription->status)->toBe('active');
});

/**
 * A customer still looking at the prompt must not have it expired out from
 * under them.
 */
it('leaves a payment younger than the window alone', function () {
    fakeRedstone([]);
    pendingRedstonePayment(dpoBuyer(), dpoPlan());

    $this->artisan('redstone:expire-pending')->assertSuccessful();

    Http::assertNothingSent();
    expect(Payment::sole()->status)->toBe('pending');
});

it('keeps sweeping when one payment cannot be checked', function () {
    $plan = dpoPlan();
    $stuck = pendingRedstonePayment(dpoBuyer(), $plan, reference: 'PY_RD_stuck');
    $paid = pendingRedstonePayment(dpoBuyer(), $plan);

    fakeRedstone([
        'PY_RD_stuck' => Http::failedConnection(),
        REDSTONE_REF => redstoneStatus('successful'),
    ]);

    $this->travel(11)->minutes();
    $this->artisan('redstone:expire-pending')->assertSuccessful();

    // Unknown is not unpaid: the one Redstone could not answer for waits for
    // the next run rather than being expired on a guess.
    expect($stuck->refresh()->status)->toBe('pending')
        ->and($paid->refresh()->status)->toBe('confirmed');
});
