<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The query string of the admin list pages (orders, products, posts,
 * customers, reviews). Each filter is one short text value; a hand-edited
 * URL such as ?q[]=x used to crash the page with a 500 — it is a 400 now.
 */
class AdminListFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_fill_keys(['q', 'search', 'status', 'trang-thai', 'rating'], ['nullable', 'string', 'max:255']);
    }

    protected function failedValidation(Validator $validator): never
    {
        abort(400);
    }
}
