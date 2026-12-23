<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AmountReceivedBelowTotalException extends Exception implements ShouldntReport
{
    public function __construct(
        public readonly int $amountReceivedPaise,
        public readonly int $grandTotalPaise,
    ) {
        parent::__construct('Amount received is below the grand total.');
    }

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'errors' => [
                'amount_received' => [$this->getMessage()],
            ],
            'amount_received_paise' => $this->amountReceivedPaise,
            'grand_total_paise' => $this->grandTotalPaise,
        ], 422);
    }
}
