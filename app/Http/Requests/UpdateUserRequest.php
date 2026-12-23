<?php

namespace App\Http\Requests;

use App\Enums\CompanyRole;
use App\Models\User;
use App\Services\CompanyMembershipGuard;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user instanceof User
            && ($this->user()?->can('update', $user) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'is_active' => ['sometimes', 'boolean'],
            'memberships' => ['required', 'array', 'min:1'],
            'memberships.*.company_id' => ['required', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'memberships.*.role' => ['required', Rule::enum(CompanyRole::class)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var User $user */
                $user = $this->route('user');

                if ($this->user()?->is($user) && ! $this->boolean('is_active')) {
                    $validator->errors()->add('is_active', 'You cannot deactivate your own account.');
                }

                if ($validator->errors()->has('memberships')) {
                    return;
                }

                $guard = app(CompanyMembershipGuard::class);
                $memberships = $this->input('memberships', []);

                if (! is_array($memberships)) {
                    return;
                }

                foreach ($guard->lastAdminRemovalMessages($user, $memberships) as $message) {
                    $validator->errors()->add('memberships', $message);
                }

                if (! $this->boolean('is_active') && $guard->isLastAdminOfAnyCompany($user)) {
                    $validator->errors()->add(
                        'is_active',
                        'This user is the last admin of a company and cannot be deactivated.'
                    );
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'password' => $this->filled('password') ? $this->input('password') : null,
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
