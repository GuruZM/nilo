<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateCompany;
use App\Enums\CompanyType;
use App\Enums\TaxRegistration;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CompanyResource;
use App\Services\SubscriptionLimitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyController extends Controller
{
    /**
     * The companies this user can act for.
     *
     * There is no switch endpoint to go with it: the API expresses the active
     * company per request through the `X-Company-Id` header, so switching is
     * something the client decides rather than something the server records.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return CompanyResource::collection(
            $request->user()->companies()->orderBy('name')->get()
        );
    }

    /**
     * Create a company from the phone, so a new account is not sent to the web
     * before it can raise its first invoice.
     *
     * The plan limit answers 402 in the same envelope as document limits, so
     * the app handles every "your plan does not cover this" the same way.
     */
    public function store(Request $request, CreateCompany $companies): JsonResponse
    {
        $user = $request->user();
        $limiter = new SubscriptionLimitService($user);

        if (! $limiter->canCreateCompany()) {
            $notice = $limiter->limitNotice('companies');

            return response()->json([
                'message' => $notice['message'],
                'error' => 'plan_limit_reached',
                'limit_notice' => $notice,
            ], 402);
        }

        if (is_string($request->input('currency_code'))) {
            $request->merge(['currency_code' => strtoupper(trim($request->input('currency_code')))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::enum(CompanyType::class)],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'email' => ['nullable', 'email', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tpin' => ['nullable', 'string', 'max:30'],

            /** Optional here, so an app that does not ask yet can still create one. Documents wait for it. */
            'tax_registration' => ['nullable', Rule::enum(TaxRegistration::class)],
            'vat_rate' => ['exclude_unless:tax_registration,vat', 'required', 'numeric', 'gt:0', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        if ($companies->nameTaken($user, $data['name'])) {
            throw ValidationException::withMessages([
                'name' => 'You already have a company with this name.',
            ]);
        }

        $company = $companies->handle($user, $data);

        return CompanyResource::make($user->companies()->findOrFail($company->id))
            ->response()
            ->setStatusCode(201);
    }
}
