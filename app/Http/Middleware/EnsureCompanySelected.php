<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\User;
use App\Services\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanySelected
{
    public function __construct(private CurrentCompany $currentCompany) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        if (! $user->is_active) {
            Auth::logout();
            $this->currentCompany->clear();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'This account is inactive.',
            ]);
        }

        $companyId = $request->session()->get('company_id');

        if ($companyId === null) {
            $companies = $user->activeCompanies()->get();

            if ($companies->count() === 1) {
                $companyId = $companies->first()->id;
                $request->session()->put('company_id', $companyId);
            } else {
                return redirect()->route('companies.select');
            }
        }

        $company = Company::query()
            ->whereKey($companyId)
            ->where('is_active', true)
            ->first();

        if ($company === null || ! $this->currentCompany->userBelongsTo($user, $company)) {
            $request->session()->forget('company_id');
            $this->currentCompany->clear();

            return redirect()->route('companies.select')->with('error', 'Select a company you belong to.');
        }

        $this->currentCompany->set($company, $user);

        return $next($request);
    }
}
