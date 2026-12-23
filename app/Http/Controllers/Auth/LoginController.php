<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function store(LoginRequest $request, CurrentCompany $currentCompany): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $currentCompany->clear();
        $request->session()->forget('company_id');

        /** @var User $user */
        $user = $request->user();
        $companies = $user->activeCompanies()->get();

        if ($companies->count() === 1) {
            $company = $companies->first();
            $request->session()->put('company_id', $company->id);
            $currentCompany->set($company, $user);

            return redirect()->intended(route('dashboard'));
        }

        return redirect()->route('companies.select');
    }

    public function destroy(Request $request, CurrentCompany $currentCompany): RedirectResponse
    {
        Auth::logout();

        $currentCompany->clear();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
