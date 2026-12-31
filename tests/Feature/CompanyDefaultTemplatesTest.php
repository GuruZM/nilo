<?php

use App\Models\Company;
use App\Models\Currency;
use App\Models\InvoiceTemplate;
use App\Models\User;
use App\Services\DocumentPrerequisites;
use App\Services\TemplateProvisioner;

use function Pest\Laravel\mock;

beforeEach(function () {
    Currency::create([
        'code' => 'ZMW',
        'name' => 'Zambian Kwacha',
        'symbol' => 'K',
        'precision' => 2,
        'is_active' => true,
    ]);
});

function createCompanyAs(User $user, string $name = 'Fresh Co'): Company
{
    test()->actingAs($user)
        ->post('/companies', [
            'name' => $name,
            'type' => 'services',
            'currency_code' => 'ZMW',
            'tax_registration' => 'tot',
        ])
        ->assertSessionHasNoErrors();

    return Company::query()->where('name', $name)->sole();
}

function templatesOf(Company $company, string $type)
{
    return InvoiceTemplate::query()
        ->where('company_id', $company->id)
        ->where('type', $type)
        ->get();
}

it('gives a new company a default invoice and quotation template', function () {
    $company = createCompanyAs(User::factory()->withSubscription()->create());

    $invoice = templatesOf($company, 'invoice')->sole();
    $quotation = templatesOf($company, 'quotation')->sole();

    expect($invoice->is_default)->toBeTrue()
        ->and($invoice->name)->toBe('Default invoice')
        ->and($quotation->is_default)->toBeTrue()
        ->and($quotation->name)->toBe('Default quotation');
});

it('lets a new company issue invoices and quotations without building a template first', function () {
    $company = createCompanyAs(User::factory()->withSubscription()->create());

    expect(DocumentPrerequisites::forInvoices($company->id)->hasTemplates())->toBeTrue()
        ->and(DocumentPrerequisites::forQuotations($company->id)->hasTemplates())->toBeTrue();
});

it('does not leave a company behind when its default templates cannot be created', function () {
    mock(TemplateProvisioner::class)
        ->shouldReceive('defaultsFor')
        ->andThrow(new RuntimeException('templates table is away'));

    $this->actingAs(User::factory()->withSubscription()->create())
        ->post('/companies', [
            'name' => 'Half Co',
            'type' => 'services',
            'currency_code' => 'ZMW',
            'tax_registration' => 'tot',
        ])
        ->assertSessionHasErrors('name');

    expect(Company::query()->count())->toBe(0)
        ->and(InvoiceTemplate::query()->count())->toBe(0);
});

it('backfills the default templates existing companies are missing', function () {
    $styled = Company::factory()->create();
    $bare = Company::factory()->create();

    $house = InvoiceTemplate::query()->create([
        'company_id' => $styled->id,
        'type' => 'invoice',
        'name' => 'House style',
        'is_default' => true,
        'settings' => ['preset' => 'meridian'],
    ]);

    $this->artisan('templates:provision-defaults')->assertSuccessful();

    expect(templatesOf($styled, 'invoice')->sole()->id)->toBe($house->id)
        ->and(templatesOf($styled, 'quotation'))->toHaveCount(1)
        ->and(templatesOf($bare, 'invoice'))->toHaveCount(1)
        ->and(templatesOf($bare, 'quotation'))->toHaveCount(1);
});

it('can be run again without duplicating templates', function () {
    $company = Company::factory()->create();

    $this->artisan('templates:provision-defaults')->assertSuccessful();
    $this->artisan('templates:provision-defaults')->assertSuccessful();

    expect(InvoiceTemplate::query()->where('company_id', $company->id)->count())->toBe(2);
});
