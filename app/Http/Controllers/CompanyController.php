<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexCompanyRequest;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Requests\UpdateCompanyRequest;
use App\Models\Company;
use App\Services\CurrentCompany;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(IndexCompanyRequest $request): View
    {
        $filters = $request->listFilters();
        $search = $filters['q'];

        $companies = Company::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['status'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($query) => $query->where('is_active', false));

        match ($filters['sort']) {
            'code' => $companies->orderBy('code', $filters['direction']),
            'status' => $companies->orderBy('is_active', $filters['direction']),
            default => $companies->orderBy('name', $filters['direction']),
        };

        return $this->listView($request, 'companies.index', 'companies.partials.results', [
            'companies' => $companies->orderBy('id')->paginate($filters['per_page'])->withQueryString(),
            'filters' => $filters,
            'activeFilterCount' => $filters['status'] ? 1 : 0,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Company::class);

        return view('companies.create');
    }

    public function store(StoreCompanyRequest $request): RedirectResponse|JsonResponse
    {
        $company = Company::query()->create([
            ...$request->safe()->only([
                'name',
                'code',
                'gstin',
                'address',
                'phone',
                'email',
            ]),
            'is_active' => true,
        ]);

        $request->user()?->companies()->syncWithoutDetaching([
            $company->id => ['role' => 'admin'],
        ]);

        return $this->savedResponse(
            $request,
            'Company created.',
            route('companies.show', $company),
        );
    }

    public function show(Company $company): View
    {
        $this->authorize('view', $company);

        $company->load(['users' => fn ($query) => $query->orderBy('name')->orderBy('id')]);

        return view('companies.show', [
            'company' => $company,
        ]);
    }

    public function edit(Company $company): View
    {
        $this->authorize('update', $company);

        return view('companies.edit', [
            'company' => $company,
        ]);
    }

    public function update(UpdateCompanyRequest $request, Company $company): RedirectResponse|JsonResponse
    {
        $company->update($request->safe()->only([
            'name',
            'code',
            'gstin',
            'address',
            'phone',
            'email',
        ]));

        return $this->savedResponse(
            $request,
            'Company updated.',
            route('companies.show', $company),
        );
    }

    public function activate(Request $request, Company $company): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $company);

        $company->update(['is_active' => true]);

        return $this->savedResponse(
            $request,
            'Company activated.',
            route('companies.show', $company),
        );
    }

    public function deactivate(Request $request, Company $company, CurrentCompany $currentCompany): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $company);

        $company->update(['is_active' => false]);

        return $this->savedResponse(
            $request,
            'Company deactivated.',
            $this->redirectAfterLeavingCompany($request, $company, $currentCompany, route('companies.show', $company)),
        );
    }

    public function destroy(Request $request, Company $company, CurrentCompany $currentCompany): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $company);

        $company->delete();

        return $this->savedResponse(
            $request,
            'Company deleted.',
            $this->redirectAfterLeavingCompany($request, $company, $currentCompany, route('companies.index')),
        );
    }

    private function redirectAfterLeavingCompany(
        Request $request,
        Company $company,
        CurrentCompany $currentCompany,
        string $fallback,
    ): string {
        if ((int) $request->session()->get('company_id') !== $company->id) {
            return $fallback;
        }

        $request->session()->forget('company_id');
        $currentCompany->clear();

        return route('companies.select');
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
