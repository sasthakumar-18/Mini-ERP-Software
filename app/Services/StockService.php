<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StockService
{
    /**
     * Decrease stock for a posted sale.
     *
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return Collection<int, StockMovement>
     */
    public function sale(array $lines, ?Model $reference = null, ?int $createdBy = null): Collection
    {
        return $this->applyOutbound($lines, StockMovementType::Sale, $reference, $createdBy);
    }

    /**
     * Lock products and reject a sale that would take any line below zero.
     *
     * @param  list<array{product_id: int, quantity: int}>  $lines
     */
    public function assertAvailableForSale(array $lines): void
    {
        $this->assertRunningInTransaction();

        $normalizedLines = $this->mergeLines($lines);
        $products = $this->lockProducts(array_column($normalizedLines, 'product_id'));

        foreach ($normalizedLines as $line) {
            $product = $products->get($line['product_id']);

            if ($product->stock_on_hand < $line['quantity']) {
                throw new InsufficientStockException(
                    $product->name,
                    $product->stock_on_hand,
                    $product->id,
                    $line['quantity'],
                );
            }
        }
    }

    /**
     * Increase stock for a posted purchase.
     *
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return Collection<int, StockMovement>
     */
    public function purchase(array $lines, ?Model $reference = null, ?int $createdBy = null): Collection
    {
        return $this->applyInbound($lines, StockMovementType::Purchase, $reference, $createdBy);
    }

    /**
     * Increase stock for a posted credit note.
     *
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return Collection<int, StockMovement>
     */
    public function creditNote(array $lines, ?Model $reference = null, ?int $createdBy = null): Collection
    {
        return $this->applyInbound($lines, StockMovementType::CreditNote, $reference, $createdBy);
    }

    /**
     * Decrease stock for a posted debit note.
     *
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return Collection<int, StockMovement>
     */
    public function debitNote(array $lines, ?Model $reference = null, ?int $createdBy = null): Collection
    {
        return $this->applyOutbound($lines, StockMovementType::DebitNote, $reference, $createdBy);
    }

    /**
     * Apply a signed stock adjustment. Negative adjustments cannot take stock below zero.
     */
    public function adjustment(
        int $productId,
        int $quantityChange,
        string $reason,
        ?int $createdBy = null,
    ): StockMovement {
        if ($quantityChange === 0) {
            throw new RuntimeException('Adjustment quantity cannot be zero.');
        }

        $this->assertRunningInTransaction();

        $products = $this->lockProducts([$productId]);
        $product = $products->get($productId);

        return $this->writeMovement(
            $product,
            StockMovementType::Adjustment,
            $quantityChange,
            null,
            $reason,
            $createdBy,
        );
    }

    /**
     * Write opposite reversal movements for a cancelled posted document.
     *
     * @return Collection<int, StockMovement>
     */
    public function reversal(Model $reference, ?string $reason = null, ?int $createdBy = null): Collection
    {
        $this->assertRunningInTransaction();

        $originalMovements = StockMovement::query()
            ->where('reference_type', $reference->getMorphClass())
            ->where('reference_id', $reference->getKey())
            ->where('type', '!=', StockMovementType::Reversal)
            ->orderBy('id')
            ->get();

        $productIds = $originalMovements->pluck('product_id')->all();
        $products = $this->lockProducts($productIds);

        $reversals = new Collection;

        foreach ($originalMovements as $movement) {
            $reversals->push($this->writeMovement(
                $products->get($movement->product_id),
                StockMovementType::Reversal,
                -1 * $movement->quantity_change,
                $reference,
                $reason,
                $createdBy,
            ));
        }

        return $reversals;
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return Collection<int, StockMovement>
     */
    private function applyOutbound(
        array $lines,
        StockMovementType $type,
        ?Model $reference,
        ?int $createdBy,
    ): Collection {
        return $this->applyLines($lines, $type, -1, $reference, $createdBy);
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return Collection<int, StockMovement>
     */
    private function applyInbound(
        array $lines,
        StockMovementType $type,
        ?Model $reference,
        ?int $createdBy,
    ): Collection {
        return $this->applyLines($lines, $type, 1, $reference, $createdBy);
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return Collection<int, StockMovement>
     */
    private function applyLines(
        array $lines,
        StockMovementType $type,
        int $direction,
        ?Model $reference,
        ?int $createdBy,
    ): Collection {
        $this->assertRunningInTransaction();

        $normalizedLines = $this->mergeLines($lines);
        $products = $this->lockProducts(array_column($normalizedLines, 'product_id'));

        $movements = new Collection;

        foreach ($normalizedLines as $line) {
            $movements->push($this->writeMovement(
                $products->get($line['product_id']),
                $type,
                $direction * $line['quantity'],
                $reference,
                null,
                $createdBy,
            ));
        }

        return $movements;
    }

    /**
     * Lock product rows in ascending id order so concurrent transactions acquire
     * the same locks in the same sequence and cannot deadlock each other.
     *
     * The caller must already have opened a database transaction; otherwise the
     * row locks would be released as soon as this query finished.
     *
     * @param  list<int>  $productIds
     * @return Collection<int, Product>
     */
    private function lockProducts(array $productIds): Collection
    {
        $ids = collect($productIds)->unique()->sort()->values();

        $products = Product::query()
            ->withTrashed()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($ids as $id) {
            if (! $products->has($id)) {
                throw new RuntimeException("Product [{$id}] was not found.");
            }
        }

        return $products;
    }

    private function writeMovement(
        Product $product,
        StockMovementType $type,
        int $quantityChange,
        ?Model $reference,
        ?string $reason,
        ?int $createdBy,
    ): StockMovement {
        $stockAfter = $product->stock_on_hand + $quantityChange;

        if ($stockAfter < 0) {
            throw new InsufficientStockException(
                $product->name,
                $product->stock_on_hand,
                $product->id,
                abs($quantityChange),
            );
        }

        $product->stock_on_hand = $stockAfter;
        $product->save();

        return StockMovement::query()->create([
            'product_id' => $product->id,
            'type' => $type,
            'quantity_change' => $quantityChange,
            'stock_after' => $stockAfter,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'reason' => $reason,
            'created_by' => $createdBy,
        ]);
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $lines
     * @return list<array{product_id: int, quantity: int}>
     */
    private function mergeLines(array $lines): array
    {
        $merged = [];

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $quantity = (int) $line['quantity'];

            if ($quantity < 1) {
                throw new RuntimeException('Stock movement quantity must be greater than zero.');
            }

            if (! isset($merged[$productId])) {
                $merged[$productId] = [
                    'product_id' => $productId,
                    'quantity' => $quantity,
                ];

                continue;
            }

            $merged[$productId]['quantity'] += $quantity;
        }

        ksort($merged);

        return array_values($merged);
    }

    private function assertRunningInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('StockService must run inside the caller\'s database transaction.');
        }
    }
}
