<?php

namespace App\Http\Requests;

use App\Support\MobileMoneyNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StartRedstoneCheckoutRequest extends FormRequest
{
    /**
     * The route already requires an authenticated, verified user; whether the
     * plan itself may be purchased is settled in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The amount is never read off the request: it is recomputed server-side
     * from the plan and the coupon.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plan_id' => 'required|exists:plans,id',
            'coupon_code' => 'nullable|string|max:64',
            // People type spaces, dashes and a leading +. The number is
            // normalised to Redstone's shape and length-checked here because a
            // malformed one still reaches the network and costs the customer a
            // try before it fails with no useful reason.
            'msisdn' => [
                'required',
                'string',
                'max:20',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (MobileMoneyNumber::normalise((string) $value, $this->country()) === null) {
                        $fail('Enter a 10-digit mobile money number, like 0971234567.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'msisdn.required' => 'Enter the mobile money number we should send the payment request to.',
        ];
    }

    /**
     * The number in Redstone's shape: country code first, digits only.
     */
    public function msisdn(): string
    {
        return (string) MobileMoneyNumber::normalise($this->string('msisdn')->toString(), $this->country());
    }

    private function country(): string
    {
        return (string) config('services.redstone.country', 'ZM');
    }
}
