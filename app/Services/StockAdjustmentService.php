<?php

namespace App\Services;

use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class StockAdjustmentService
{
    public function __construct(private StockService $stock) {}

    public function adjust(int $productId, int $quantityChange, string $reason): StockMovement
    {
        return DB::transaction(fn (): StockMovement => $this->stock->adjustment(
            $productId,
            $quantityChange,
            $reason,
        ));
    }
}
