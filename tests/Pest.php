<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * A subscriber with nothing bought yet.
 */
function dpoBuyer(): App\Models\User
{
    return App\Models\User::factory()->create();
}

/**
 * @param  array<string, mixed>  $overrides
 */
function dpoPlan(array $overrides = []): App\Models\Plan
{
    return App\Models\Plan::factory()->create([
        'slug' => 'standard',
        'name' => 'Standard',
        'price' => 100000,
        'currency_code' => 'ZMW',
        'billing_period' => 'monthly',
        'is_active' => true,
        'is_public' => true,
        ...$overrides,
    ]);
}

/**
 * A subscriber part-way through a paid period — the state an upgrade starts
 * from, and the one the pending-row bug used to wipe out.
 */
function activeSubscriber(?App\Models\Plan $plan = null): App\Models\User
{
    $user = App\Models\User::factory()->create();

    /** Plan slugs are unique, so a second subscriber joins the first's plan. */
    $plan ??= App\Models\Plan::query()->where('slug', 'standard')->first() ?? dpoPlan();

    App\Models\Subscription::create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'status' => 'active',
        'starts_at' => now(),
        'ends_at' => now()->addMonth(),
        'payment_method' => 'bank_transfer',
    ]);

    return $user->refresh();
}

/**
 * DPO answers every request with the same XML envelope, whatever was asked.
 */
function dpoResponse(string $body): string
{
    return '<?xml version="1.0" encoding="utf-8"?><API3G>'.$body.'</API3G>';
}

function fakeCreateToken(string $token = 'TOKEN123'): void
{
    Illuminate\Support\Facades\Http::fake([
        'secure.3gdirectpay.com/*' => Illuminate\Support\Facades\Http::response(dpoResponse(
            "<Result>000</Result><TransToken>{$token}</TransToken><TransRef>REF123</TransRef>"
        )),
    ]);
}

function fakeVerify(string $code, string $explanation = 'Whatever'): void
{
    Illuminate\Support\Facades\Http::fake([
        'secure.3gdirectpay.com/*' => Illuminate\Support\Facades\Http::response(dpoResponse(
            "<Result>{$code}</Result><ResultExplanation>{$explanation}</ResultExplanation>"
        )),
    ]);
}

/**
 * A payment already handed off to DPO, waiting on an outcome — the state every
 * callback and reconciliation test starts from.
 */
function pendingDpoPayment(
    App\Models\User $user,
    App\Models\Plan $plan,
    ?App\Models\Coupon $coupon = null,
    string $token = 'TOKEN123',
): App\Models\Payment {
    $subscription = App\Models\Subscription::create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'status' => 'pending_payment',
        'starts_at' => now(),
        'payment_method' => App\Models\Payment::METHOD_DPO,
    ]);

    return App\Models\Payment::factory()->dpo()->create([
        'user_id' => $user->id,
        'subscription_id' => $subscription->id,
        'plan_id' => $plan->id,
        'coupon_id' => $coupon?->id,
        'coupon_code' => $coupon?->code,
        'amount' => $plan->price,
        'original_amount' => $plan->price,
        'currency_code' => $plan->currency_code,
        'charged_amount' => $plan->price,
        'charged_currency_code' => $plan->currency_code,
        'dpo_transaction_token' => $token,
    ]);
}

/*
|--------------------------------------------------------------------------
| Redstone helpers
|--------------------------------------------------------------------------
|
| Redstone is faked endpoint by endpoint, keyed by the path under v1/payment/,
| with stray requests refused — so a test that forgets to answer a call fails
| loudly instead of letting the real gateway answer it.
|
*/

const REDSTONE_REF = 'PY_RD_c04dd4b425';

/**
 * @param  array<string, mixed>  $responses
 */
function fakeRedstone(array $responses): void
{
    Illuminate\Support\Facades\Http::preventStrayRequests();

    Illuminate\Support\Facades\Http::fake(collect($responses)
        ->mapWithKeys(fn (mixed $response, string $path): array => ["api.redstonepgs.com/v1/payment/{$path}" => $response])
        ->all());
}

/**
 * Redstone's envelope: `status` is about the request, the payment's own
 * status lives inside `data`.
 *
 * @param  array<string, mixed>  $data
 */
function redstoneReply(array $data, int $status = 200): mixed
{
    return Illuminate\Support\Facades\Http::response([
        'status' => 'success',
        'code' => $status,
        'message' => 'success',
        'data' => $data,
    ], $status);
}

/**
 * What POST v1/payment/init answers: the payment is open, nothing has reached
 * the phone.
 */
function redstoneOpened(string $reference = REDSTONE_REF): mixed
{
    return redstoneReply([
        'payment_link' => 'https://merchant.redstonepgs.com/checkout/'.$reference,
        'reference' => $reference,
        'payment_id' => 'b05d7e8a',
        'status' => 'pending',
    ]);
}

/**
 * What POST v1/payment/pay/{reference} answers once the prompt is on its way.
 */
function redstonePrompted(): mixed
{
    return redstoneReply([
        'message' => 'payment sent for processing',
        'method' => 'mobilemoney',
        'payment_status' => 'pending',
        'operator' => 'Airtel',
    ]);
}

/**
 * What GET v1/payment/{reference} answers. The live API carries the failure
 * code as reason_for_failure, an empty string on success.
 */
function redstoneStatus(string $status, string $reason = '', string $reference = REDSTONE_REF): mixed
{
    return redstoneReply(['reference' => $reference, 'status' => $status, 'reason_for_failure' => $reason]);
}

/**
 * Both gateway calls answering happily: the payment opens and the prompt goes out.
 */
function fakeRedstonePrompt(): void
{
    fakeRedstone(['init' => redstoneOpened(), 'pay/'.REDSTONE_REF => redstonePrompted()]);
}

/**
 * A payment whose prompt is out on the phone — the state every webhook, status
 * page and sweep test starts from.
 */
function pendingRedstonePayment(
    App\Models\User $user,
    App\Models\Plan $plan,
    ?App\Models\Coupon $coupon = null,
    string $reference = REDSTONE_REF,
): App\Models\Payment {
    $subscription = App\Models\Subscription::create([
        'user_id' => $user->id,
        'plan_id' => $plan->id,
        'status' => 'pending_payment',
        'starts_at' => now(),
        'payment_method' => App\Models\Payment::METHOD_REDSTONE,
        'payment_reference' => $reference,
    ]);

    return App\Models\Payment::factory()->redstone()->create([
        'user_id' => $user->id,
        'subscription_id' => $subscription->id,
        'plan_id' => $plan->id,
        'coupon_id' => $coupon?->id,
        'coupon_code' => $coupon?->code,
        'amount' => $plan->price,
        'original_amount' => $plan->price,
        'currency_code' => $plan->currency_code,
        'charged_amount' => $plan->price,
        'charged_currency_code' => $plan->currency_code,
        'redstone_reference' => $reference,
        'phone_number' => '260971234567',
    ]);
}

/**
 * A user with an active company, an invoice template and one client, which is
 * the minimum state the invoice create endpoint accepts.
 *
 * @return array{0: \App\Models\User, 1: \App\Models\Client, 2: \App\Models\InvoiceTemplate}
 */
function invoiceCreationContext(?string $clientEmail): array
{
    $user = App\Models\User::factory()->withSubscription()->create();
    $company = App\Models\Company::factory()->create(['currency_code' => 'ZMW']);

    $user->companies()->attach($company->id, [
        'is_owner' => true,
        'status' => 'active',
    ]);
    $user->forceFill(['current_company_id' => $company->id])->save();

    $client = App\Models\Client::factory()->create([
        'company_id' => $company->id,
        'email' => $clientEmail,
    ]);

    $template = App\Models\InvoiceTemplate::create([
        'company_id' => $company->id,
        'name' => 'Default',
        'type' => 'invoice',
        'is_default' => true,
        'settings' => [],
    ]);

    return [$user, $client, $template];
}

/**
 * Registers the user's active company for VAT, which is what puts a rate on
 * its invoices and quotations. Companies from the factory are on turnover tax.
 */
function chargeVat(App\Models\User $user, float $rate = 16): void
{
    App\Models\Company::query()->whereKey($user->current_company_id)->update([
        'tax_registration' => 'vat',
        'vat_rate' => $rate,
    ]);
}

/**
 * The quotation equivalent of {@see invoiceCreationContext()} — the template is
 * scoped to the quotation type, which is what the create endpoint requires.
 *
 * @return array{0: \App\Models\User, 1: \App\Models\Client, 2: \App\Models\InvoiceTemplate}
 */
function quotationCreationContext(?string $clientEmail): array
{
    [$user, $client] = invoiceCreationContext($clientEmail);

    $template = App\Models\InvoiceTemplate::create([
        'company_id' => $user->current_company_id,
        'name' => 'Default quotation',
        'type' => 'quotation',
        'is_default' => true,
        'settings' => [],
    ]);

    return [$user, $client, $template];
}

/**
 * @return array<string, mixed>
 */
function quotationPayload(App\Models\Client $client, App\Models\InvoiceTemplate $template, bool $sendToClient): array
{
    return [
        'client_id' => $client->id,
        'quotation_template_id' => $template->id,
        'issue_date' => '2026-07-01',
        'valid_until' => '2026-07-31',
        'currency_code' => 'ZMW',
        'status' => 'draft',
        'quotation_discount' => 0,
        'tax_percent' => 0,
        'send_to_client' => $sendToClient,
        'items' => [
            [
                'description' => 'Consulting',
                'quantity' => 2,
                'unit_price' => 500,
                'discount' => 0,
            ],
        ],
    ];
}

/**
 * An invoice worth `$total` in the acting user's active company, ready to be
 * paid against.
 *
 * @return array{0: \App\Models\User, 1: \App\Models\Invoice}
 */
function payableInvoiceContext(float $total = 5000.0): array
{
    [$user, $client, $template] = invoiceCreationContext('client@example.com');

    $invoice = App\Models\Invoice::query()->create([
        'company_id' => $user->current_company_id,
        'client_id' => $client->id,
        'invoice_template_id' => $template->id,
        'number' => 'INV-000001',
        'issue_date' => '2026-07-01',
        'due_date' => '2026-07-31',
        'currency_code' => 'ZMW',
        'subtotal' => $total,
        'total' => $total,
        'status' => 'sent',
    ]);

    return [$user, $invoice];
}

/**
 * @return array<string, mixed>
 */
function invoicePayload(App\Models\Client $client, App\Models\InvoiceTemplate $template, bool $sendToClient): array
{
    return [
        'client_id' => $client->id,
        'invoice_template_id' => $template->id,
        'issue_date' => '2026-07-01',
        'due_date' => '2026-07-31',
        'currency_code' => 'ZMW',
        'status' => 'pending',
        'has_delivery_note' => false,
        'is_recurring' => false,
        'invoice_discount' => 0,
        'tax_percent' => 0,
        'send_to_client' => $sendToClient,
        'items' => [
            [
                'description' => 'Consulting',
                'quantity' => 2,
                'unit_price' => 500,
                'discount' => 0,
            ],
        ],
    ];
}

/**
 * A user with an active company and one supplier — the minimum state the
 * purchase order endpoint accepts.
 *
 * @return array{0: \App\Models\User, 1: \App\Models\Supplier}
 */
function purchaseOrderContext(): array
{
    [$user] = invoiceCreationContext('client@example.com');

    $supplier = App\Models\Supplier::factory()->create([
        'company_id' => $user->current_company_id,
    ]);

    return [$user, $supplier];
}

/**
 * @return array<string, mixed>
 */
function purchaseOrderPayload(App\Models\Supplier $supplier, float $unitPrice = 2500): array
{
    return [
        'supplier_id' => $supplier->id,
        'issue_date' => '2026-07-01',
        'expected_date' => '2026-08-15',
        'currency_code' => 'ZMW',
        'status' => 'draft',
        'purchase_order_discount' => 0,
        'tax_percent' => 0,
        'items' => [
            [
                'description' => 'Steel bolts',
                'unit' => 'box',
                'quantity' => 2,
                'unit_price' => $unitPrice,
                'discount' => 0,
            ],
        ],
    ];
}

/**
 * A credit note form submission against `$invoice`.
 *
 * `currency_code` is deliberately included even though the controller never
 * reads it — the real form does send one, and the tests need a value present to
 * prove it is ignored in favour of the invoice's own currency.
 *
 * @return array<string, mixed>
 */
function creditNotePayload(App\Models\Invoice $invoice, float $unitPrice = 1000, string $status = 'issued'): array
{
    return [
        'invoice_id' => $invoice->id,
        'issue_date' => '2026-07-15',
        'currency_code' => 'ZMW',
        'status' => $status,
        'reason' => 'Goods returned',
        'credit_note_discount' => 0,
        'tax_percent' => 0,
        'items' => [
            [
                'description' => 'Returned consulting hours',
                'quantity' => 1,
                'unit_price' => $unitPrice,
                'discount' => 0,
            ],
        ],
    ];
}

/**
 * A standalone receipt form submission — money received with no invoice behind
 * it, which is the whole point of the payload.
 *
 * @return array<string, mixed>
 */
function standaloneReceiptPayload(App\Models\Client $client, float $amount = 1500): array
{
    return [
        'client_id' => $client->id,
        'amount' => $amount,
        'currency_code' => 'ZMW',
        'paid_on' => '2026-07-20',
        'method' => 'cash',
        'reference' => null,
        'description' => 'Deposit on borehole installation',
    ];
}

/*
|--------------------------------------------------------------------------
| Mobile API helpers
|--------------------------------------------------------------------------
|
| API feature tests authenticate with a real bearer token rather than
| `actingAs`, so the token guard, the company header and the subscription gate
| are all genuinely exercised on the way in — the same path a phone takes.
|
*/

/**
 * Headers for an authenticated, company-scoped API call.
 *
 * The company is named explicitly because that is how the API works: nothing
 * is read from the session, so a test that omits it is testing the fallback,
 * not the normal case.
 *
 * @return array<string, string>
 */
function apiHeaders(App\Models\User $user, ?int $companyId = null, string $device = 'Pixel 8'): array
{
    $headers = ['Authorization' => 'Bearer '.$user->createToken($device)->plainTextToken];

    $companyId ??= $user->current_company_id;

    if ($companyId) {
        $headers['X-Company-Id'] = (string) $companyId;
    }

    return $headers;
}

/**
 * A user on a subscription who owns one company, with a client and an invoice
 * template ready — the API twin of {@see invoiceCreationContext()}.
 *
 * @return array{0: \App\Models\User, 1: \App\Models\Client, 2: \App\Models\InvoiceTemplate, 3: array<string, string>}
 */
function apiContext(?string $clientEmail = null): array
{
    [$user, $client, $template] = invoiceCreationContext($clientEmail);

    return [$user, $client, $template, apiHeaders($user)];
}
