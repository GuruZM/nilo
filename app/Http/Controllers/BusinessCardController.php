<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BusinessCardController extends Controller
{
    private function resolveCompanyId(Request $request): ?int
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        $companyId = (int) ($user->current_company_id ?? 0);

        if ($companyId && $user->isMemberOfCompany($companyId)) {
            return $companyId;
        }

        $fallbackCompanyId = (int) ($user->companies()
            ->orderBy('companies.name')
            ->value('companies.id') ?? 0);

        if ($fallbackCompanyId) {
            $user->forceFill(['current_company_id' => $fallbackCompanyId])->save();
        }

        return $fallbackCompanyId ?: null;
    }

    /**
     * The card generator. Nothing is stored: the company profile and the
     * signed-in user seed the form, and the browser renders and exports it.
     */
    public function index(Request $request): Response
    {
        $companyId = $this->resolveCompanyId($request);

        $company = $companyId
            ? Company::query()->find($companyId, ['id', 'name', 'email', 'phone', 'address', 'tpin', 'logo_path', 'primary_color'])
            : null;

        return Inertia::render('BusinessCards/Index', [
            'company' => $company ? [
                'name' => $company->name,
                'email' => $company->email,
                'phone' => $company->phone,
                'address' => $company->address,
                'tpin' => $company->tpin,
                'logo_url' => $company->logo_url,
                'primary_color' => $company->primary_color,
            ] : null,
            'holder' => [
                'name' => $request->user()->name,
                'email' => $request->user()->email,
            ],
            'hasActiveCompany' => (bool) $company,
        ]);
    }
}
