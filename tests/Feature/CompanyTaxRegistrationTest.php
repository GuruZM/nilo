<?php

use App\Enums\TaxRegistration;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\Quotation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A company is registered for turnover tax, VAT or neither. That choice, and the
 * rate that goes with VAT, decide the tax on its invoices and quotations.
 */
beforeEach(function () {
    Currency::query()->updateOrCreate(['code' => 'ZMW'], [
        'name' => 'Zambian Kwacha', 'symbol' => 'K', 'precision' => 2, 'is_active' => true,
    ]);
});

/**
 * An invoice or quotation ready to post, with no tax rate on it.
 *
 * @return array{0: User, 1: array<string, mixed>, 2: class-string}
 */
function untaxedDocument(string $kind): array
{
    [$user, $client, $quotationTemplate] = quotationCreationContext('client@example.com');

    $invoiceTemplate = InvoiceTemplate::query()
        ->where('company_id', $user->current_company_id)->where('type', 'invoice')->firstOrFail();

    $payload = $kind === 'invoices'
        ? invoicePayload($client, $invoiceTemplate, false)
        : quotationPayload($client, $quotationTemplate, false);
    unset($payload['tax_percent']);

    return [$user, $payload, $kind === 'invoices' ? Invoice::class : Quotation::class];
}

function forgetTaxRegistration(User $user): void
{
    Company::query()->whereKey($user->current_company_id)->update(['tax_registration' => null, 'vat_rate' => null]);
}

dataset('sales documents', ['invoices', 'quotations']);

/* ------------------------------------------------------------- Documents -- */

it('puts the company VAT rate on a new document', function (string $kind) {
    [$user, $payload, $model] = untaxedDocument($kind);
    chargeVat($user, 16);

    $this->actingAs($user)->post("/{$kind}", $payload)->assertSessionHasNoErrors();

    $document = $model::query()->firstOrFail();

    /** Prices are tax-inclusive, so the client pays the same 1,000 either way. */
    expect((float) $document->tax_percent)->toBe(16.0)
        ->and((float) $document->total)->toBe(1000.0)
        ->and((float) $document->tax_total)->toBe(137.93);
})->with('sales documents');

it('puts no VAT on a document from a company that is not VAT registered', function (string $kind, string $registration) {
    [$user, $payload, $model] = untaxedDocument($kind);
    Company::query()->whereKey($user->current_company_id)->update(['tax_registration' => $registration]);

    $this->actingAs($user)->post("/{$kind}", $payload)->assertSessionHasNoErrors();

    $document = $model::query()->firstOrFail();

    expect((float) $document->tax_percent)->toBe(0.0)
        ->and((float) $document->tax_total)->toBe(0.0)
        ->and((float) $document->total)->toBe(1000.0);
})->with('sales documents')->with(['tot', 'none']);

it('refuses a rate the company does not charge instead of changing it quietly', function (string $kind) {
    [$user, $payload, $model] = untaxedDocument($kind);

    /** On turnover tax first, then VAT registered at 16%. */
    foreach ([[16, 'is not VAT registered'], [0, 'charges VAT at 16%'], [15, 'charges VAT at 16%']] as $index => [$rate, $reason]) {
        if ($index === 1) {
            chargeVat($user, 16);
        }

        $this->actingAs($user)
            ->post("/{$kind}", [...$payload, 'tax_percent' => $rate])
            ->assertSessionHasErrors('tax_percent');

        $this->withHeaders(apiHeaders($user))
            ->postJson(route("api.v1.{$kind}.store"), [...$payload, 'tax_percent' => $rate])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tax_percent' => $reason]);
    }

    expect($model::query()->count())->toBe(0);
})->with('sales documents');

it('uses the company rate over the API, sent along or left out', function (string $kind) {
    [$user, $payload] = untaxedDocument($kind);
    chargeVat($user, 16);

    foreach ([$payload, [...$payload, 'tax_percent' => 16]] as $body) {
        $response = $this->withHeaders(apiHeaders($user))
            ->postJson(route("api.v1.{$kind}.store"), $body)
            ->assertCreated();

        expect((float) $response->json('data.tax_percent'))->toBe(16.0);
    }
})->with('sales documents');

it('asks for the registration before a new document', function (string $kind) {
    [$user, $payload, $model] = untaxedDocument($kind);
    forgetTaxRegistration($user);

    $this->actingAs($user)->post("/{$kind}", $payload)->assertSessionHasErrors('prerequisites');

    $this->actingAs($user)
        ->get("/{$kind}/create")
        ->assertInertia(fn (Assert $page) => $page
            ->where('taxRegistered', false)
            ->where('prerequisites.blockers.0.key', 'tax_registration'));

    $this->withHeaders(apiHeaders($user))
        ->postJson(route("api.v1.{$kind}.store"), $payload)
        ->assertStatus(422)
        ->assertJsonPath('error', 'prerequisites_unmet')
        ->assertJsonPath('blockers.0.key', 'tax_registration');

    expect($model::query()->count())->toBe(0);
})->with('sales documents');

it('hands each form the rate it will be saved with', function (string $kind) {
    [$user] = untaxedDocument($kind);
    chargeVat($user, 17.5);

    $this->actingAs($user)
        ->get("/{$kind}/create")
        ->assertInertia(fn (Assert $page) => $page->where('taxPercent', 17.5));
})->with('sales documents');

it('leaves saved documents alone when the company changes', function () {
    [$user, $payload] = untaxedDocument('invoices');
    chargeVat($user, 16);
    $this->actingAs($user)->post('/invoices', $payload);

    Company::query()->whereKey($user->current_company_id)->update(['tax_registration' => 'tot', 'vat_rate' => null]);

    $invoice = Invoice::query()->firstOrFail();

    $this->actingAs($user)->get("/invoices/{$invoice->id}")->assertOk();

    expect((float) $invoice->tax_percent)->toBe(16.0)
        ->and((float) $invoice->tax_total)->toBe(137.93);
});

/** Billing repeats what was quoted, so nothing has to be chosen for it. */
it('invoices a quotation at the rate it was quoted', function () {
    [$user, $payload] = untaxedDocument('quotations');
    chargeVat($user, 16);
    $this->actingAs($user)->post('/quotations', $payload);
    forgetTaxRegistration($user);

    $quotation = Quotation::query()->firstOrFail();

    $this->actingAs($user)
        ->post("/quotations/{$quotation->id}/invoice")
        ->assertSessionHasNoErrors();

    expect((float) Invoice::query()->firstOrFail()->tax_percent)->toBe(16.0);
});

/* ---------------------------------------------------------- Credit notes -- */

it('credits an invoice at the rate it was charged', function () {
    [$user, $invoice] = payableInvoiceContext();
    $invoice->update(['tax_percent' => 16]);

    /** The company has since moved to turnover tax, which changes nothing here. */
    $payload = creditNotePayload($invoice, 1160);
    unset($payload['tax_percent']);

    $this->actingAs($user)->post('/credit-notes', $payload)->assertSessionHasNoErrors();

    $note = CreditNote::query()->firstOrFail();

    expect((float) $note->tax_percent)->toBe(16.0)
        ->and((float) $note->tax_total)->toBe(160.0);
});

it('refuses a credit note at another rate than its invoice', function () {
    [$user, $invoice] = payableInvoiceContext();
    $invoice->update(['tax_percent' => 16]);

    $this->withHeaders(apiHeaders($user))
        ->postJson(route('api.v1.credit-notes.store'), [...creditNotePayload($invoice, 100), 'tax_percent' => 0])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['tax_percent' => 'which is 16%']);

    expect(CreditNote::query()->count())->toBe(0);
});

it('gives the credit note form the rate of each invoice', function () {
    [$user, $invoice] = payableInvoiceContext();
    $invoice->update(['tax_percent' => 17.5]);

    $this->actingAs($user)
        ->get('/credit-notes/create')
        ->assertInertia(fn (Assert $page) => $page->where('invoices.0.tax_percent', 17.5));
});

/* --------------------------------------------------------------- Company -- */

it('requires a new company to choose TOT, VAT or None', function () {
    $user = User::factory()->withSubscription()->create();
    $company = ['name' => 'Undecided Co', 'type' => 'services', 'currency_code' => 'ZMW'];

    $this->actingAs($user)->post('/companies', $company)->assertSessionHasErrors('tax_registration');
    $this->actingAs($user)
        ->post('/companies', [...$company, 'tax_registration' => 'both'])
        ->assertSessionHasErrors('tax_registration');

    expect(Company::query()->where('name', 'Undecided Co')->exists())->toBeFalse();
});

it('asks a VAT registered company for its rate', function (mixed $rate) {
    $user = User::factory()->withSubscription()->create();

    $this->actingAs($user)
        ->post('/companies', [
            'name' => 'Vat Co', 'type' => 'services', 'currency_code' => 'ZMW',
            'tax_registration' => 'vat', 'vat_rate' => $rate,
        ])
        ->assertSessionHasErrors('vat_rate');

    expect(Company::query()->where('name', 'Vat Co')->exists())->toBeFalse();
})->with([null, '', '0', '-1', '101', 'sixteen']);

it('saves the choice, and drops the rate of a company that is not VAT registered', function (string $registration) {
    $user = User::factory()->withSubscription()->create();

    $this->actingAs($user)
        ->post('/companies', [
            'name' => 'Vat Co', 'type' => 'services', 'currency_code' => 'ZMW',
            'tax_registration' => 'vat', 'vat_rate' => '16',
        ])
        ->assertSessionHasNoErrors();

    $company = Company::query()->where('name', 'Vat Co')->firstOrFail();

    expect($company->tax_registration)->toBe(TaxRegistration::Vat)
        ->and($company->vat_rate)->toBe(16.0)
        ->and($company->salesTaxPercent())->toBe(16.0);

    /** The form still holds the old rate when the choice is switched. */
    $this->actingAs($user)
        ->put("/companies/{$company->id}", [
            'name' => 'Vat Co', 'type' => 'services', 'currency_code' => 'ZMW',
            'tax_registration' => $registration, 'vat_rate' => '16',
        ])
        ->assertSessionHasNoErrors();

    expect($company->fresh()->tax_registration)->toBe(TaxRegistration::from($registration))
        ->and($company->fresh()->vat_rate)->toBeNull()
        ->and($company->fresh()->salesTaxPercent())->toBe(0.0);
})->with(['tot', 'none']);

it('shows the registration on the companies page and over the API', function () {
    [$user] = invoiceCreationContext(null);
    chargeVat($user, 17.5);

    $this->actingAs($user)
        ->get('/companies')
        ->assertInertia(fn (Assert $page) => $page
            ->where('companies.0.tax_registration', 'vat')
            ->where('companies.0.vat_rate', 17.5));

    $this->withHeaders(apiHeaders($user))
        ->getJson(route('api.v1.companies.index'))
        ->assertOk()
        ->assertJsonPath('data.0.tax_registration', 'vat')
        ->assertJsonPath('data.0.vat_rate', 17.5);
});

it('takes the choice when a company is created over the API, and waits for it when it is not sent', function () {
    $user = activeSubscriber(dpoPlan(['max_companies' => 3]));
    $user->forceFill(['email_verified_at' => now()])->save();
    $company = ['name' => 'Kabwe Traders', 'type' => 'products', 'currency_code' => 'ZMW'];
    $headers = apiHeaders($user);

    $this->withHeaders($headers)
        ->postJson(route('api.v1.companies.store'), [...$company, 'tax_registration' => 'vat'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('vat_rate');

    $this->withHeaders($headers)
        ->postJson(route('api.v1.companies.store'), [...$company, 'tax_registration' => 'vat', 'vat_rate' => 16])
        ->assertCreated()
        ->assertJsonPath('data.tax_registration', 'vat');

    $this->withHeaders($headers)
        ->postJson(route('api.v1.companies.store'), [...$company, 'name' => 'Later Traders'])
        ->assertCreated()
        ->assertJsonPath('data.tax_registration', null);
});
