<?php

namespace App\Actions;

use App\Enums\TaxRegistration;
use App\Models\Company;
use App\Models\User;
use App\Services\TemplateProvisioner;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;

/**
 * The one way a company comes into being.
 *
 * Shared by the web form and the mobile API so both land the same three things
 * together: the company, its owner's seat, and its default templates. A company
 * with no template cannot issue a document, so they are never written apart.
 */
class CreateCompany
{
    public function __construct(private TemplateProvisioner $templates) {}

    /**
     * @param  array{name: string, type: string, currency_code: string, email?: ?string, phone?: ?string, tpin?: ?string, tax_registration?: ?string, vat_rate?: float|string|null, address?: ?string, primary_color?: ?string}  $data
     */
    public function handle(User $user, array $data, ?string $logoPath = null): Company
    {
        $company = DB::transaction(function () use ($user, $data, $logoPath): Company {
            $company = Company::create([
                'owner_id' => $user->id,
                'name' => $data['name'],
                'slug' => Slug::uniqueCompanySlug($data['name']),
                'type' => $data['type'],
                'currency_code' => strtoupper($data['currency_code']),
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'tpin' => $data['tpin'] ?? null,
                'tax_registration' => $data['tax_registration'] ?? null,
                'vat_rate' => ($data['tax_registration'] ?? null) === TaxRegistration::Vat->value ? $data['vat_rate'] : null,
                'address' => $data['address'] ?? null,
                'primary_color' => $data['primary_color'] ?? null,
                'logo_path' => $logoPath,
            ]);

            $company->users()->attach($user->id, [
                'is_owner' => true,
                'status' => 'active',
            ]);

            $this->templates->defaultsFor($company->id);

            return $company;
        });

        if (! $user->current_company_id) {
            $user->forceFill(['current_company_id' => $company->id])->save();
        }

        return $company;
    }

    /** Owners may not hold two companies of the same name. */
    public function nameTaken(User $user, string $name): bool
    {
        return Company::where('owner_id', $user->id)
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->exists();
    }
}
