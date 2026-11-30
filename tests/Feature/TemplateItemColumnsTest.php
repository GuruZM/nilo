<?php

use App\Enums\DocumentType;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceTemplate;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Services\InvoiceDocumentRenderer;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Currency::create([
        'code' => 'ZMW',
        'name' => 'Zambian Kwacha',
        'symbol' => 'K',
        'precision' => 2,
        'is_active' => true,
    ]);

    Mail::fake();
});

/**
 * @return array{0: User, 1: Company}
 */
function columnsTenant(): array
{
    $user = User::factory()->withSubscription()->create();
    $company = Company::factory()->create(['owner_id' => $user->id]);
    $user->companies()->attach($company->id, ['is_owner' => true, 'status' => 'active']);
    $user->forceFill(['current_company_id' => $company->id])->save();

    return [$user, $company];
}

/**
 * A car-hire firm's columns: billed by the day, with the vehicle on each line.
 *
 * @return list<array{key: string, type: string, label: string, visible: bool}>
 */
function carHireColumns(): array
{
    return [
        ['key' => 'description', 'type' => 'description', 'label' => 'Service', 'visible' => true],
        ['key' => 'vehicle', 'type' => 'text', 'label' => 'Vehicle reg', 'visible' => true],
        ['key' => 'quantity', 'type' => 'quantity', 'label' => 'Days', 'visible' => true],
        ['key' => 'unit_price', 'type' => 'unit_price', 'label' => 'Daily rate', 'visible' => true],
        ['key' => 'amount', 'type' => 'amount', 'label' => 'Fee', 'visible' => true],
    ];
}

/**
 * A consultant's columns: one fee per line, no quantity or unit price.
 *
 * @return list<array{key: string, type: string, label: string, visible: bool}>
 */
function lumpSumColumns(): array
{
    return [
        ['key' => 'description', 'type' => 'description', 'label' => 'Deliverable', 'visible' => true],
        ['key' => 'quantity', 'type' => 'quantity', 'label' => 'Qty', 'visible' => false],
        ['key' => 'unit_price', 'type' => 'unit_price', 'label' => 'Unit price', 'visible' => false],
        ['key' => 'amount', 'type' => 'amount', 'label' => 'Amount', 'visible' => true],
    ];
}

/**
 * @param  list<array<string, mixed>>  $columns
 * @param  list<array<string, mixed>>  $items
 */
function renderColumnsSheet(string $preset, array $columns, array $items, DocumentType $type = DocumentType::Invoice): string
{
    $settings = app(InvoiceDocumentRenderer::class)->normalizedSettings(new InvoiceTemplate([
        'settings' => ['preset' => $preset, 'columns' => $columns],
    ]));

    return view('invoices.templates.default', [
        'company' => (object) ['name' => 'Nilo Labs Ltd', 'address' => 'Lusaka', 'email' => 'billing@nilo.ai'],
        'client' => (object) ['name' => 'Resonant Technologies', 'email' => 'accounts@resonant.tech'],
        'template' => new InvoiceTemplate(['settings' => $settings]),
        'currency' => (object) ['code' => 'ZMW', 'symbol' => 'K', 'precision' => 2],
        'invoice' => ['number' => 'INV-000123', 'issue_date' => '2026-01-03', 'due_date' => '2026-01-10'],
        'items' => $items,
        'settings' => $settings,
        'documentType' => $type,
        'mode' => 'preview',
    ])->render();
}

/* ---------------------------- Saving ---------------------------- */

it('saves the columns a template is built with', function (string $path) {
    [$user, $company] = columnsTenant();

    $this->actingAs($user)
        ->post($path, [
            'name' => 'Car hire',
            'is_default' => true,
            'settings' => ['preset' => 'wave_premium', 'columns' => carHireColumns()],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect($path);

    $template = InvoiceTemplate::query()->where('company_id', $company->id)->sole();

    expect($template->settings['columns'])->toBe(carHireColumns());
})->with(['/settings/invoice-templates', '/settings/quotation-templates']);

it('replaces the column list outright when a column is removed', function () {
    [$user, $company] = columnsTenant();

    $template = InvoiceTemplate::create([
        'company_id' => $company->id,
        'name' => 'Car hire',
        'type' => 'invoice',
        'is_default' => true,
        'settings' => ['preset' => 'wave_premium', 'columns' => carHireColumns()],
    ]);

    $withoutVehicle = array_values(array_filter(carHireColumns(), fn (array $c) => $c['key'] !== 'vehicle'));

    $this->actingAs($user)
        ->put("/settings/invoice-templates/{$template->id}", [
            'name' => 'Car hire',
            'settings' => ['columns' => $withoutVehicle],
        ])
        ->assertSessionHasNoErrors();

    expect(array_column($template->fresh()->settings['columns'], 'key'))
        ->toBe(['description', 'quantity', 'unit_price', 'amount']);
});

it('keeps the saved columns when an update does not send any', function () {
    [$user, $company] = columnsTenant();

    $template = InvoiceTemplate::create([
        'company_id' => $company->id,
        'name' => 'Car hire',
        'type' => 'invoice',
        'is_default' => true,
        'settings' => ['preset' => 'wave_premium', 'columns' => carHireColumns()],
    ]);

    $this->actingAs($user)
        ->put("/settings/invoice-templates/{$template->id}", [
            'name' => 'Renamed',
            'settings' => ['brand' => ['accent' => '#000000']],
        ])
        ->assertSessionHasNoErrors();

    expect($template->fresh()->settings['columns'])->toBe(carHireColumns());
});

it('refuses columns it cannot print', function (array $columns, string $errorKey) {
    [$user] = columnsTenant();

    $this->actingAs($user)
        ->post('/settings/invoice-templates', [
            'name' => 'Broken',
            'settings' => ['columns' => $columns],
        ])
        ->assertSessionHasErrors($errorKey);

    expect(InvoiceTemplate::query()->count())->toBe(0);
})->with([
    'too many custom columns' => [[
        ...carHireColumns(),
        ['key' => 'a', 'type' => 'text', 'label' => 'A'],
        ['key' => 'b', 'type' => 'text', 'label' => 'B'],
        ['key' => 'c', 'type' => 'text', 'label' => 'C'],
    ], 'settings.columns'],
    'two columns with one key' => [[
        ['key' => 'serial', 'type' => 'text', 'label' => 'Serial'],
        ['key' => 'serial', 'type' => 'text', 'label' => 'Serial again'],
    ], 'settings.columns.0.key'],
    'a heading left blank' => [[
        ['key' => 'serial', 'type' => 'text', 'label' => ''],
    ], 'settings.columns.0.label'],
    'a key that is not a slug' => [[
        ['key' => 'Serial No', 'type' => 'text', 'label' => 'Serial'],
    ], 'settings.columns.0.key'],
    'an unknown column type' => [[
        ['key' => 'total2', 'type' => 'formula', 'label' => 'Formula'],
    ], 'settings.columns.0.type'],
]);

/* ---------------------------- Printing ---------------------------- */

it('prints the template headings and the custom values on each sheet', function (string $preset) {
    $html = renderColumnsSheet($preset, carHireColumns(), [[
        'description' => 'Airport transfer',
        'quantity' => 3,
        'unit_price' => 850,
        'line_total' => 2550,
        'custom_fields' => ['vehicle' => 'BAK 4421'],
    ]]);

    expect($html)->toContain('>Service<')
        ->toContain('>Vehicle reg<')
        ->toContain('>Days<')
        ->toContain('>Daily rate<')
        ->toContain('>Fee<')
        ->toContain('BAK 4421')
        ->toContain('Airport transfer');
})->with(['wave_premium', 'meridian']);

it('leaves quantity and unit price off a lump-sum template', function (string $preset, string $quantityHeading, string $priceHeading) {
    $html = renderColumnsSheet($preset, lumpSumColumns(), [[
        'description' => 'Brand strategy',
        'quantity' => 1,
        'unit_price' => 12000,
        'line_total' => 12000,
    ]]);

    expect($html)->toContain('>Deliverable<')
        ->toContain('>Amount<')
        ->toContain('12,000.00')
        ->not->toContain($quantityHeading)
        ->not->toContain($priceHeading);
})->with([
    'wave premium' => ['wave_premium', '>Qty<', '>Unit price<'],
    'meridian' => ['meridian', '>Qty<', '>Unit price<'],
]);

it('still prints the quantity on a delivery note even when the template hides it', function () {
    $html = renderColumnsSheet('wave_premium', lumpSumColumns(), [[
        'description' => 'Cement bags',
        'quantity' => 40,
        'unit_price' => 0,
    ]], DocumentType::DeliveryNote);

    expect($html)->toContain('>Qty<')
        ->toContain('40.00')
        ->not->toContain('>Amount<');
});

it('escapes custom values rather than printing them as markup', function () {
    $html = renderColumnsSheet('wave_premium', carHireColumns(), [[
        'description' => 'Transfer',
        'quantity' => 1,
        'unit_price' => 100,
        'custom_fields' => ['vehicle' => '<script>alert(1)</script>'],
    ]]);

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('prints templates saved before columns existed exactly as before', function () {
    $html = renderColumnsSheet('wave_premium', [], [[
        'description' => 'Setup',
        'quantity' => 1,
        'unit_price' => 2500,
    ]]);

    expect($html)->toContain('>Item Description<')
        ->toContain('>Price<')
        ->toContain('>Qty<')
        ->toContain('>Total<');
});

/* ---------------------------- Documents ---------------------------- */

it('stores the custom values entered on each invoice line', function () {
    [$user, $client, $template] = invoiceCreationContext('client@example.com');
    $template->update(['settings' => ['columns' => carHireColumns()]]);

    $payload = invoicePayload($client, $template, false);
    $payload['items'] = [
        ['description' => 'Airport transfer', 'quantity' => 3, 'unit_price' => 850, 'discount' => 0, 'custom_fields' => ['vehicle' => '  BAK 4421 ']],
        ['description' => 'Fuel top-up', 'quantity' => 1, 'unit_price' => 300, 'discount' => 0, 'custom_fields' => ['vehicle' => '']],
    ];

    $this->actingAs($user)->post('/invoices', $payload)->assertSessionHasNoErrors();

    $items = InvoiceItem::query()->orderBy('sort_order')->get();

    expect($items[0]->custom_fields)->toBe(['vehicle' => 'BAK 4421'])
        ->and($items[1]->custom_fields)->toBeNull()
        ->and((float) Invoice::query()->sole()->total)->toBe(2850.0);
});

it('stores the custom values entered on each quotation line', function () {
    [$user, $client, $template] = quotationCreationContext('client@example.com');

    $payload = quotationPayload($client, $template, false);
    $payload['items'][0]['custom_fields'] = ['serial' => 'SN-001'];

    $this->actingAs($user)->post('/quotations', $payload)->assertSessionHasNoErrors();

    expect(QuotationItem::query()->sole()->custom_fields)->toBe(['serial' => 'SN-001']);
});

it('refuses custom values that are not plain text', function () {
    [$user, $client, $template] = invoiceCreationContext('client@example.com');

    $payload = invoicePayload($client, $template, false);
    $payload['items'][0]['custom_fields'] = ['vehicle' => ['nested']];

    $this->actingAs($user)
        ->post('/invoices', $payload)
        ->assertSessionHasErrors('items.0.custom_fields.vehicle');
});

it('carries the custom values over when a quotation is billed', function () {
    [$user, $client, $template] = quotationCreationContext('client@example.com');

    $quotation = Quotation::query()->create([
        'company_id' => $user->current_company_id,
        'client_id' => $client->id,
        'quotation_template_id' => $template->id,
        'number' => 'QUO-000001',
        'issue_date' => '2026-07-01',
        'currency_code' => 'ZMW',
        'subtotal' => 2550,
        'total' => 2550,
        'status' => 'sent',
    ]);

    QuotationItem::query()->create([
        'quotation_id' => $quotation->id,
        'description' => 'Airport transfer',
        'quantity' => 3,
        'unit_price' => 850,
        'line_total' => 2550,
        'custom_fields' => ['vehicle' => 'BAK 4421'],
        'sort_order' => 0,
    ]);

    $this->actingAs($user)->post("/quotations/{$quotation->id}/invoice")->assertRedirect();

    expect(InvoiceItem::query()->sole()->custom_fields)->toBe(['vehicle' => 'BAK 4421']);
});

it('hands the create forms each template with the columns it prints', function (string $path, string $component, string $type) {
    [$user, $client, $template] = $type === 'quotation'
        ? quotationCreationContext('client@example.com')
        : invoiceCreationContext('client@example.com');

    $template->update(['settings' => ['preset' => 'meridian', 'columns' => lumpSumColumns()]]);

    $this->actingAs($user)
        ->get($path)
        ->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->where('templates.0.id', $template->id)
            ->where('templates.0.columns', lumpSumColumns())
        );
})->with([
    'invoice' => ['/invoices/create', 'Invoices/Create', 'invoice'],
    'quotation' => ['/quotations/create', 'Quotations/Create', 'quotation'],
]);

it('hands the create forms the preset defaults for a template with no columns saved', function () {
    [$user, , $template] = invoiceCreationContext('client@example.com');

    $this->actingAs($user)
        ->get('/invoices/create')
        ->assertInertia(fn (Assert $page) => $page
            ->where('templates.0.columns.1.key', 'unit_price')
            ->where('templates.0.columns.1.label', 'Price')
        );
});

it('hands the detail pages the columns the document prints with', function () {
    [$user, $client, $template] = invoiceCreationContext('client@example.com');
    $template->update(['settings' => ['columns' => carHireColumns()]]);

    $payload = invoicePayload($client, $template, false);
    $payload['items'][0]['custom_fields'] = ['vehicle' => 'BAK 4421'];
    $this->actingAs($user)->post('/invoices', $payload)->assertSessionHasNoErrors();

    $invoice = Invoice::query()->sole();

    $this->actingAs($user)
        ->get("/invoices/{$invoice->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invoices/show')
            ->where('itemColumns', carHireColumns())
            ->where('invoice.items.0.custom_fields', ['vehicle' => 'BAK 4421'])
        );
});

it('hands the quotation detail page its template columns', function () {
    [$user, $client, $template] = quotationCreationContext('client@example.com');
    $template->update(['settings' => ['columns' => lumpSumColumns()]]);

    $this->actingAs($user)->post('/quotations', quotationPayload($client, $template, false))->assertSessionHasNoErrors();

    $quotation = Quotation::query()->sole();

    $this->actingAs($user)
        ->get("/quotations/{$quotation->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('Quotations/show')
            ->where('itemColumns', lumpSumColumns())
        );
});

it('falls back to the preset columns on the detail page when the template has none saved', function () {
    [$user, $client, $template] = invoiceCreationContext('client@example.com');

    $this->actingAs($user)->post('/invoices', invoicePayload($client, $template, false))->assertSessionHasNoErrors();

    $this->actingAs($user)
        ->get('/invoices/'.Invoice::query()->sole()->id)
        ->assertInertia(fn (Assert $page) => $page
            ->where('itemColumns.0.label', 'Item Description')
            ->where('itemColumns.3.label', 'Total')
        );
});
