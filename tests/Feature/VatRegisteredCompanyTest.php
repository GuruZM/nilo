<?php

use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceTemplate;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A company that says it is VAT registered has to state a rate on every priced
 * document it raises. One that is not carries on as before.
 */
beforeEach(function () {
    Currency::query()->updateOrCreate(['code' => 'ZMW'], [
        'name' => 'Zambian Kwacha', 'symbol' => 'K', 'precision' => 2, 'is_active' => true,
    ]);
});

/**
 * One of each priced document, ready to post, with everything it points at.
 *
 * @return array{user: User, url: string, page: string, payload: array<string, mixed>, model: class-string}
 */
function pricedDocument(string $kind, bool $vatRegistered): array
{
    [$user, $client, $quotationTemplate] = quotationCreationContext('client@example.com');
    $companyId = (int) $user->current_company_id;

    Company::query()->whereKey($companyId)->update(['vat_registered' => $vatRegistered]);

    $invoiceTemplate = InvoiceTemplate::query()
        ->where('company_id', $companyId)->where('type', 'invoice')->firstOrFail();

    $payload = match ($kind) {
        'invoices' => invoicePayload($client, $invoiceTemplate, false),
        'quotations' => quotationPayload($client, $quotationTemplate, false),
        'credit-notes' => creditNotePayload(Invoice::query()->create([
            'company_id' => $companyId,
            'client_id' => $client->id,
            'invoice_template_id' => $invoiceTemplate->id,
            'number' => 'INV-000001',
            'issue_date' => '2026-07-01',
            'due_date' => '2026-07-31',
            'currency_code' => 'ZMW',
            'subtotal' => 5000,
            'total' => 5000,
            'status' => 'sent',
        ])),
        'purchase-orders' => purchaseOrderPayload(Supplier::factory()->create(['company_id' => $companyId])),
    };

    return [
        'user' => $user,
        'url' => "/{$kind}",
        'page' => "/{$kind}/create",
        'payload' => $payload,
        'model' => match ($kind) {
            'invoices' => Invoice::class,
            'quotations' => Quotation::class,
            'credit-notes' => CreditNote::class,
            'purchase-orders' => PurchaseOrder::class,
        },
    ];
}

dataset('priced documents', ['invoices', 'quotations', 'credit-notes', 'purchase-orders']);

/* ------------------------------------------------------------- Documents -- */

it('refuses a document with no tax rate once the company is VAT registered', function (string $kind) {
    $document = pricedDocument($kind, vatRegistered: true);
    $before = $document['model']::query()->count();

    $leftOut = $document['payload'];
    unset($leftOut['tax_percent']);

    foreach ([$leftOut, [...$leftOut, 'tax_percent' => '']] as $payload) {
        $this->actingAs($document['user'])
            ->post($document['url'], $payload)
            ->assertSessionHasErrors([
                'tax_percent' => 'This company is VAT registered, so a tax rate is required. Enter 0 if no VAT applies.',
            ]);
    }

    expect($document['model']::query()->count())->toBe($before);
})->with('priced documents');

it('accepts any stated rate from a VAT registered company, a zero one included', function (string $kind, int $rate) {
    $document = pricedDocument($kind, vatRegistered: true);

    $this->actingAs($document['user'])
        ->post($document['url'], [...$document['payload'], 'tax_percent' => $rate])
        ->assertSessionHasNoErrors();

    expect((float) $document['model']::query()->latest('id')->first()->tax_percent)->toBe((float) $rate);
})->with('priced documents')->with([0, 16]);

it('leaves the rate optional for a company that is not VAT registered', function (string $kind) {
    $document = pricedDocument($kind, vatRegistered: false);
    unset($document['payload']['tax_percent']);

    $this->actingAs($document['user'])
        ->post($document['url'], $document['payload'])
        ->assertSessionHasNoErrors();

    expect((float) $document['model']::query()->latest('id')->first()->tax_percent)->toBe(0.0);
})->with('priced documents');

it('holds the API to the same rule', function (string $kind) {
    $document = pricedDocument($kind, vatRegistered: true);
    $headers = apiHeaders($document['user']);
    $missing = $document['payload'];
    unset($missing['tax_percent']);

    $this->withHeaders($headers)
        ->postJson(route("api.v1.{$kind}.store"), $missing)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['tax_percent' => 'VAT registered']);

    $this->withHeaders($headers)
        ->postJson(route("api.v1.{$kind}.store"), [...$document['payload'], 'tax_percent' => 0])
        ->assertCreated();
})->with('priced documents');

it('tells each document form whether the rate is required', function (string $kind) {
    foreach ([true, false] as $registered) {
        $document = pricedDocument($kind, vatRegistered: $registered);

        $this->actingAs($document['user'])
            ->get($document['page'])
            ->assertInertia(fn (Assert $page) => $page->where('taxRateRequired', $registered));
    }
})->with('priced documents');

/**
 * The bill repeats what was quoted. A 0% on an older quotation may never have
 * been chosen, but the client agreed to that total, so it is not reopened here.
 */
it('still invoices a quotation made before the company registered', function () {
    [$user, $client, $template] = quotationCreationContext('client@example.com');

    $this->actingAs($user)
        ->post('/quotations', quotationPayload($client, $template, false))
        ->assertSessionHasNoErrors();

    Company::query()->whereKey($user->current_company_id)->update(['vat_registered' => true]);

    $quotation = Quotation::query()->firstOrFail();

    $this->actingAs($user)
        ->post("/quotations/{$quotation->id}/invoice")
        ->assertSessionHasNoErrors();

    expect((float) Invoice::query()->firstOrFail()->total)->toBe((float) $quotation->total);
});

/* --------------------------------------------------------------- Company -- */

it('leaves a company unregistered unless told otherwise', function () {
    $user = User::factory()->withSubscription()->create();

    $this->actingAs($user)
        ->post('/companies', ['name' => 'Plain Co', 'type' => 'services', 'currency_code' => 'ZMW'])
        ->assertSessionHasNoErrors();

    expect(Company::query()->where('name', 'Plain Co')->firstOrFail()->vat_registered)->toBeFalse();
});

it('records VAT registration when a company is created', function () {
    $user = User::factory()->withSubscription()->create();

    $this->actingAs($user)
        ->post('/companies', ['name' => 'Vat Co', 'type' => 'services', 'currency_code' => 'ZMW', 'vat_registered' => '1'])
        ->assertSessionHasNoErrors();

    expect(Company::query()->where('name', 'Vat Co')->firstOrFail()->vat_registered)->toBeTrue();
});

it('switches VAT registration on and off, and keeps it when a form does not mention it', function () {
    [$user] = invoiceCreationContext(null);
    $company = Company::query()->findOrFail($user->current_company_id);
    $details = ['name' => $company->name, 'type' => 'services', 'currency_code' => 'ZMW'];

    foreach ([['vat_registered' => '1', 'expected' => true], ['expected' => true], ['vat_registered' => '0', 'expected' => false]] as $step) {
        $this->actingAs($user)
            ->put("/companies/{$company->id}", [...$details, ...array_diff_key($step, ['expected' => null])])
            ->assertSessionHasNoErrors();

        expect($company->fresh()->vat_registered)->toBe($step['expected']);
    }
});

it('shows VAT registration to the companies page and the API', function () {
    [$user] = invoiceCreationContext(null);
    Company::query()->whereKey($user->current_company_id)->update(['vat_registered' => true]);

    $this->actingAs($user)
        ->get('/companies')
        ->assertInertia(fn (Assert $page) => $page->where('companies.0.vat_registered', true));

    $this->withHeaders(apiHeaders($user))
        ->getJson(route('api.v1.companies.index'))
        ->assertOk()
        ->assertJsonPath('data.0.vat_registered', true);
});
