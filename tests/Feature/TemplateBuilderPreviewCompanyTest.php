<?php

use App\Models\Company;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  array<string, mixed>  $companyAttributes
 * @return array{0: User, 1: Company}
 */
function builderTenant(array $companyAttributes = []): array
{
    $user = User::factory()->withSubscription()->create();
    $company = Company::factory()->create(['owner_id' => $user->id, ...$companyAttributes]);
    $user->companies()->attach($company->id, ['is_owner' => true, 'status' => 'active']);
    $user->forceFill(['current_company_id' => $company->id])->save();

    return [$user, $company];
}

it('hands the builder the active company for its preview', function (string $path) {
    [$user] = builderTenant([
        'name' => 'Resonant Technologies',
        'address' => 'Ibex Hill, Lusaka',
        'phone' => '+260 971 234 567',
        'email' => 'accounts@resonant.tech',
        'tpin' => '1001234567',
        'logo_path' => 'company-logos/resonant.png',
    ]);

    $this->actingAs($user)
        ->get($path)
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/invoicetemplates/builder')
            ->where('company.name', 'Resonant Technologies')
            ->where('company.address', 'Ibex Hill, Lusaka')
            ->where('company.phone', '+260 971 234 567')
            ->where('company.email', 'accounts@resonant.tech')
            ->where('company.tpin', '1001234567')
            ->where('company.logo_url', fn (string $url): bool => str_ends_with($url, 'company-logos/resonant.png'))
        );
})->with(['/settings/invoice-templates/create', '/settings/quotation-templates/create']);

it('passes a company with only a name through with its gaps left empty', function () {
    [$user] = builderTenant([
        'name' => 'Bare Co',
        'address' => null,
        'phone' => null,
        'email' => null,
        'tpin' => null,
        'logo_path' => null,
    ]);

    $this->actingAs($user)
        ->get('/settings/invoice-templates/create')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('company.name', 'Bare Co')
            ->where('company.address', null)
            ->where('company.phone', null)
            ->where('company.email', null)
            ->where('company.tpin', null)
            ->where('company.logo_url', null)
        );
});

it('previews the active company rather than a sample one', function () {
    $builder = file_get_contents(__DIR__.'/../../resources/js/pages/settings/invoicetemplates/builder.tsx');

    expect($builder)
        ->not->toContain('Nilo Labs')
        ->toContain('company: PreviewCompany;');
});

it('explains what each builder section changes and tags the preview it points at', function () {
    $builder = file_get_contents(__DIR__.'/../../resources/js/pages/settings/invoicetemplates/builder.tsx');

    expect($builder)
        ->toContain('<BuilderNav')
        ->toContain('<PreviewGuide')
        ->toContain("eyebrow: 'Preset'")
        ->not->toContain('function Stepper(');

    foreach (['preset', 'style', 'layout', 'content', 'review'] as $section) {
        expect($builder)->toContain("    {$section}: {\n        title: ");
    }

    foreach (['sheet', 'header', 'client', 'totals', 'table', 'blocks', 'footer'] as $region) {
        expect(substr_count($builder, "data-region=\"{$region}\""))
            ->toBeGreaterThanOrEqual(2, "both preview sheets should tag the {$region} region");
    }
});

it('lets the preview sheet take edits in place from the tablet breakpoint up', function () {
    $builder = file_get_contents(__DIR__.'/../../resources/js/pages/settings/invoicetemplates/builder.tsx');

    expect($builder)
        ->toContain('<SheetEditable.Provider value={sheetEditable}>')
        ->toContain('const sheetEditable = !useIsMobile();')
        ->toContain('<SheetBankLines');

    expect(substr_count($builder, 'edits={sheetEdits}'))->toBe(2);

    foreach (['Terms', 'Footer text', 'Tagline'] as $field) {
        expect($builder)->toContain("label=\"{$field}\"");
    }

    foreach (['show_logo', 'show_client_email', 'show_contact_person', 'show_notes', 'show_bank_details', 'show_terms', 'show_signature'] as $key) {
        expect($builder)->toMatch("/edits\\.setVisibility\\(\\s*'{$key}',\\s*v,?\\s*\\)/");
    }
});
