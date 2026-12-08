<?php

namespace Webkul\Shop\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\Core\Rules\PhoneNumber;
use Webkul\Customer\Rules\VatIdRule;
use Webkul\Shop\Http\Requests\Concerns\NormalizesPhoneInput;

class CartAddressRequest extends FormRequest
{
    use NormalizesPhoneInput;

    /**
     * Rules.
     *
     * @var array
     */
    protected $rules = [];

    /**
     * Determine if the product is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize phone numbers before validation.
     */
    protected function prepareForValidation(): void
    {
        foreach (['billing', 'shipping'] as $type) {
            $address = $this->input($type);

            if (! is_array($address) || ! is_string($address['phone'] ?? null)) {
                continue;
            }

            $address['phone'] = $this->normalizePhoneValue($address['phone']);

            $this->merge([$type => $address]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        if ($this->has('billing')) {
            $this->mergeAddressRules('billing');
        }

        if (! $this->input('billing.use_for_shipping')) {
            $this->mergeAddressRules('shipping');
        }

        return $this->rules;
    }

    /**
     * Merge new address rules.
     */
    private function mergeAddressRules(string $addressType): void
    {
        $this->mergeWithRules([
            "{$addressType}.company_name" => ['nullable'],
            "{$addressType}.first_name" => ['required'],
            "{$addressType}.last_name" => ['required'],
            "{$addressType}.email" => ['nullable', 'email'],
            "{$addressType}.address" => ['nullable', 'array'],
            "{$addressType}.notes" => ['nullable', 'string'],
            "{$addressType}.city" => ['required'],
            "{$addressType}.country" => core()->isCountryRequired() ? ['required'] : ['nullable'],
            "{$addressType}.state" => ['required'],
            "{$addressType}.postcode" => ['nullable'],
            "{$addressType}.phone" => ['required', new PhoneNumber],
        ]);

        if ($addressType == 'billing') {
            $this->mergeWithRules([
                "{$addressType}.vat_id" => [(new VatIdRule)->setCountry($this->input('billing.country'))],
            ]);
        }
    }

    /**
     * Merge additional rules.
     */
    private function mergeWithRules($rules): void
    {
        $this->rules = array_merge($this->rules, $rules);
    }
}
