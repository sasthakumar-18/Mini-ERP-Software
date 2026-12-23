<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SelectCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company_id' => [
                'required',
                'integer',
                Rule::exists('companies', 'id')->where('is_active', true)->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('company_id')) {
                    return;
                }

                $user = $this->user();
                $companyId = $this->integer('company_id');

                if ($user === null || ! $user->companies()->where('companies.id', $companyId)->exists()) {
                    $validator->errors()->add('company_id', 'You do not have access to the selected company.');
                }
            },
        ];
    }

    public function company(): Company
    {
        return Company::query()->findOrFail($this->integer('company_id'));
    }
}
