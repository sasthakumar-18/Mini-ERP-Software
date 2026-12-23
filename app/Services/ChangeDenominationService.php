<?php

namespace App\Services;

class ChangeDenominationService
{
    /**
     * @var list<int>
     */
    private const RUPEE_DENOMINATIONS = [500, 200, 100, 50, 20, 10, 5, 2, 1];

    /**
     * Break a paise amount into Indian rupee notes and coins.
     *
     * @return array{notes: list<array{denomination_rupees: int, count: int}>, remaining_paise: int}
     */
    public function breakdown(int $amountPaise): array
    {
        $remainingRupees = intdiv($amountPaise, 100);
        $remainingPaise = $amountPaise % 100;
        $notes = [];

        foreach (self::RUPEE_DENOMINATIONS as $denomination) {
            $count = intdiv($remainingRupees, $denomination);

            if ($count > 0) {
                $notes[] = [
                    'denomination_rupees' => $denomination,
                    'count' => $count,
                ];
            }

            $remainingRupees -= $count * $denomination;
        }

        return [
            'notes' => $notes,
            'remaining_paise' => $remainingPaise,
        ];
    }
}
