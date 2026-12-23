<?php

namespace App\Http\Controllers;

use App\Http\Requests\SelectCompanyRequest;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CompanySelectionController extends Controller
{
    public function create(Request $request, CurrentCompany $currentCompany): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $companies = $user->activeCompanies()->get();

        if ($companies->isEmpty()) {
            return view('companies.select', [
                'companies' => $companies,
            ]);
        }

        if ($companies->count() === 1) {
            $company = $companies->first();
            $request->session()->put('company_id', $company->id);
            $currentCompany->set($company, $user);

            return redirect()->intended(route('dashboard'));
        }

        return view('companies.select', [
            'companies' => $companies,
        ]);
    }

    public function store(SelectCompanyRequest $request, CurrentCompany $currentCompany): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $request->company();

        $request->session()->put('company_id', $company->id);
        $currentCompany->set($company, $user);

        return redirect()->intended(route('dashboard'));
    }

    public function switch(SelectCompanyRequest $request, CurrentCompany $currentCompany): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $request->company();

        $request->session()->put('company_id', $company->id);
        $currentCompany->set($company, $user);

        return redirect()->route('dashboard')->with('success', 'Switched to '.$company->name.'.');
    }
}
