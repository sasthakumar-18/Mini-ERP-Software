<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function (Model $model): void {
            if (CompanyScope::isBypassed() && $model->getAttribute('company_id') !== null) {
                return;
            }

            $model->setAttribute('company_id', app(CurrentCompany::class)->requireId());
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Run a callback with the company global scope removed from every business model.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutCompanyScope(callable $callback): mixed
    {
        return CompanyScope::bypass($callback);
    }

    /**
     * Restore serialized models by primary key even when no company context is set.
     *
     * Queued jobs unserialize Eloquent models before handle() runs, so the company
     * scope cannot yet filter by the active tenant. Primary keys are globally unique.
     *
     * @param  mixed  $ids
     */
    public function newQueryForRestoration($ids)
    {
        return $this->newQueryWithoutScope(CompanyScope::class)->whereKey($ids);
    }
}
