<?php

namespace App\Http\Controllers;

use App\Enums\CompanyRole;
use App\Http\Requests\IndexUserRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyMembershipGuard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(IndexUserRequest $request): View
    {
        $filters = $request->listFilters();
        $search = $filters['q'];

        $users = User::query()
            ->with(['companies' => fn ($query) => $query->orderBy('name')])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['status'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($query) => $query->where('is_active', false));

        match ($filters['sort']) {
            'email' => $users->orderBy('email', $filters['direction']),
            'status' => $users->orderBy('is_active', $filters['direction']),
            default => $users->orderBy('name', $filters['direction']),
        };

        return $this->listView($request, 'users.index', 'users.partials.results', [
            'users' => $users->orderBy('id')->paginate($filters['per_page'])->withQueryString(),
            'filters' => $filters,
            'activeFilterCount' => $filters['status'] ? 1 : 0,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('users.create', $this->formData());
    }

    public function store(StoreUserRequest $request): RedirectResponse|JsonResponse
    {
        $user = DB::transaction(function () use ($request): User {
            $user = User::query()->create($request->safe()->only([
                'name',
                'email',
                'password',
                'is_active',
            ]));

            $user->companies()->sync($this->membershipSync($request->memberships()));

            return $user;
        });

        return $this->savedResponse(
            $request,
            'User created.',
            route('users.show', $user),
        );
    }

    public function show(User $user, CompanyMembershipGuard $guard): View
    {
        $this->authorize('view', $user);

        $user->load(['companies' => fn ($query) => $query->orderBy('name')->orderBy('id')]);

        return view('users.show', [
            'user' => $user,
            'isLastAdmin' => $guard->isLastAdminOfAnyCompany($user),
        ]);
    }

    public function edit(User $user, CompanyMembershipGuard $guard): View
    {
        $this->authorize('update', $user);

        $user->load('companies');

        return view('users.edit', [
            'user' => $user,
            ...$this->formData($user),
            'lastAdminCompanyIds' => $guard->companiesWhereUserIsLastAdmin($user)->pluck('id')->all(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user, CompanyMembershipGuard $guard): RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($request, $user, $guard): void {
            $companyIds = collect($request->memberships())
                ->pluck('company_id')
                ->merge($user->companies()->pluck('companies.id'))
                ->unique()
                ->sort()
                ->values()
                ->all();

            Company::query()->whereKey($companyIds)->orderBy('id')->lockForUpdate()->get();

            $messages = $guard->lastAdminRemovalMessages($user, $request->memberships());

            if ($messages !== []) {
                throw ValidationException::withMessages([
                    'memberships' => $messages,
                ]);
            }

            if (! $request->boolean('is_active') && $guard->isLastAdminOfAnyCompany($user)) {
                throw ValidationException::withMessages([
                    'is_active' => 'This user is the last admin of a company and cannot be deactivated.',
                ]);
            }

            $attributes = $request->safe()->only([
                'name',
                'email',
                'is_active',
            ]);

            if ($request->filled('password')) {
                $attributes['password'] = $request->validated('password');
            }

            $user->update($attributes);
            $user->companies()->sync($this->membershipSync($request->memberships()));
        });

        return $this->savedResponse(
            $request,
            'User updated.',
            route('users.show', $user),
        );
    }

    public function activate(Request $request, User $user): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $user);

        $user->update(['is_active' => true]);

        return $this->savedResponse(
            $request,
            'User activated.',
            route('users.show', $user),
        );
    }

    public function deactivate(Request $request, User $user, CompanyMembershipGuard $guard): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $user);

        if ($request->user()?->is($user)) {
            return $this->rejectedResponse($request, 'You cannot deactivate your own account.');
        }

        $blocked = DB::transaction(function () use ($user, $guard): bool {
            $this->lockUserCompanies($user);

            if ($guard->isLastAdminOfAnyCompany($user)) {
                return true;
            }

            $user->update(['is_active' => false]);

            return false;
        });

        if ($blocked) {
            return $this->rejectedResponse($request, 'This user is the last admin of a company and cannot be deactivated.');
        }

        return $this->savedResponse(
            $request,
            'User deactivated.',
            route('users.show', $user),
        );
    }

    public function destroy(Request $request, User $user, CompanyMembershipGuard $guard): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $user);

        try {
            $blocked = DB::transaction(function () use ($user, $guard): bool {
                $this->lockUserCompanies($user);

                if ($guard->isLastAdminOfAnyCompany($user)) {
                    return true;
                }

                $user->companies()->detach();
                $user->delete();

                return false;
            });
        } catch (QueryException) {
            return $this->rejectedResponse(
                $request,
                'This user has created records and cannot be deleted. Deactivate the account instead.',
            );
        }

        if ($blocked) {
            return $this->rejectedResponse($request, 'This user is the last admin of a company and cannot be deleted.');
        }

        return $this->savedResponse(
            $request,
            'User deleted.',
            route('users.index'),
        );
    }

    /**
     * @return array{companies: Collection<int, Company>, roles: array<string, string>, memberships: array<int, string>, lastAdminCompanyIds: list<int>}
     */
    private function formData(?User $user = null): array
    {
        $memberships = [];

        if ($user !== null) {
            foreach ($user->companies as $company) {
                $memberships[$company->id] = (string) $company->pivot->role;
            }
        }

        return [
            'companies' => Company::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'code', 'is_active']),
            'roles' => collect(CompanyRole::cases())->mapWithKeys(
                fn (CompanyRole $role): array => [$role->value => $role->label()]
            )->all(),
            'memberships' => $memberships,
            'lastAdminCompanyIds' => [],
        ];
    }

    private function lockUserCompanies(User $user): void
    {
        $companyIds = $user->companies()
            ->pluck('companies.id')
            ->sort()
            ->values()
            ->all();

        Company::query()->whereKey($companyIds)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * @param  list<array{company_id: int, role: string}>  $memberships
     * @return array<int, array{role: string}>
     */
    private function membershipSync(array $memberships): array
    {
        $sync = [];

        foreach ($memberships as $membership) {
            $sync[(int) $membership['company_id']] = ['role' => $membership['role']];
        }

        return $sync;
    }

    private function rejectedResponse(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
            ], 422);
        }

        return back()->with('error', $message);
    }

    private function savedResponse(Request $request, string $message, string $redirect): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json([
                'message' => $message,
                'redirect' => $redirect,
            ]);
        }

        return redirect()->to($redirect)->with('success', $message);
    }
}
