<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The query string of the product listing and search pages. Every value
 * here is read straight back by the filter sidebar and chips, so a
 * hand-edited URL (sort[]=x, min_price=abc) would crash the page with a
 * 500 — this turns it into a 400 before anything renders.
 */
class ProductFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Ordinary typing, not tampering, so it is fixed up rather than refused:
     * a long pasted product name, a price typed as "10.000.000" or "-1".
     */
    protected function prepareForValidation(): void
    {
        $clean = [];

        if (is_string($q = $this->query('q'))) {
            $clean['q'] = mb_substr($q, 0, 100);
        }

        foreach (['min_price', 'max_price'] as $key) {
            if (is_string($price = $this->query($key))) {
                $digits = str_replace(['.', ',', ' '], '', $price);
                $clean[$key] = ctype_digit($digits) ? $digits : null;
            }
        }

        // The page views read request() (the original), not this copy of it.
        $this->merge($clean);
        request()->merge($clean);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:30'],
            'category' => ['nullable', 'string', 'max:100'],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'in_stock' => ['nullable', 'string', 'max:5'],
            // series/storage/color take one value (a quick-filter link) or
            // a flat list (checkboxes) — never anything nested.
            'series' => ['nullable'],
            'series.*' => ['string', 'max:100'],
            'storage' => ['nullable'],
            'storage.*' => ['string', 'max:50'],
            'color' => ['nullable'],
            'color.*' => ['string', 'max:100'],
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort(400);
    }
}
