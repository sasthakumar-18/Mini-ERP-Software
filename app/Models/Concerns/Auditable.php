<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::creating(function (Model $model): void {
            $userId = static::actingUserId();

            if ($userId !== null) {
                $model->setAttribute('created_by', $userId);
            }
        });

        static::updating(function (Model $model): void {
            if (! $model->auditsUpdatedBy()) {
                return;
            }

            $userId = static::actingUserId();

            if ($userId !== null) {
                $model->setAttribute('updated_by', $userId);
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function auditsUpdatedBy(): bool
    {
        return true;
    }

    protected static function actingUserId(): ?int
    {
        return app(CurrentCompany::class)->userId() ?? Auth::id();
    }
}
