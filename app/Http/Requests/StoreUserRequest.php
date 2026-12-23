<?php

namespace App\Http\Requests;

use App\Enums\CompanyRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'is_active' => ['sometimes', 'boolean'],
            'memberships' => ['required', 'array', 'min:1'],
            'memberships.*.company_id' => ['required', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'memberships.*.role' => ['required', Rule::enum(CompanyRole::class)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'memberships' => $this->normalizedMemberships(),
        ]);
    }

    /**
     * @return list<array{company_id: int, role: string}>
     */
    public function memberships(): array
    {
        return $this->validated('memberships');
    }

    /**
     * @return list<array{company_id: mixed, role: mixed}>
     */
    private function normalizedMemberships(): array
    {
        $memberships = $this->input('memberships', []);

        if (! is_array($memberships)) {
            return [];
        }

        return collect($memberships)
            ->filter(fn (mixed $membership): bool => is_array($membership) && filled($membership['company_id'] ?? null))
            ->map(fn (array $membership): array => [
                'company_id' => $membership['company_id'],
                'role' => $membership['role'] ?? null,
            ])
            ->unique('company_id')
            ->values()
            ->all();
    }
}
