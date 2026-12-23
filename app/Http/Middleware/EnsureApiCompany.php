<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\User;
use App\Services\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiCompany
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

        if (! $user instanceof User || ! $user->is_active) {
            abort(403, 'This account is inactive.');
        }

        $companyId = $this->companyIdFromRequest($request);

        if ($companyId === null) {
            abort(403, 'Select a company you belong to.');
        }

        $company = Company::query()
            ->whereKey($companyId)
            ->where('is_active', true)
            ->first();

        if ($company === null || ! $this->currentCompany->userBelongsTo($user, $company)) {
            abort(403, 'You are not a member of this company.');
        }

        $this->currentCompany->set($company, $user);

        return $next($request);
    }

    private function companyIdFromRequest(Request $request): ?int
    {
        $header = $request->header('X-Company-Id');

        if (is_string($header) && $header !== '') {
            return ctype_digit($header) ? (int) $header : null;
        }

        if (! $request->hasSession()) {
            return null;
        }

        $sessionCompanyId = $request->session()->get('company_id');

        return is_numeric($sessionCompanyId) ? (int) $sessionCompanyId : null;
    }
}
