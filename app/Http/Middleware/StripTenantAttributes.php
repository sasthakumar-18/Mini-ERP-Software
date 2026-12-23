<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StripTenantAttributes
{
    /**
     * @var list<string>
     */
    private array $blocked = [
        'company_id',
        'created_by',
        'updated_by',
    ];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $allowsCompanySelection = $request->routeIs('companies.select.store', 'companies.switch');

        foreach ($this->blocked as $attribute) {
            if ($allowsCompanySelection && $attribute === 'company_id') {
                continue;
            }

            $request->request->remove($attribute);
            $request->query->remove($attribute);
            $request->json()?->remove($attribute);
        }

        return $next($request);
    }
}
