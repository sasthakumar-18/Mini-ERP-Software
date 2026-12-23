<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('debit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('debit_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_invoice_item_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_cost_paise');
            $table->decimal('tax_percent', 5, 2);
            $table->unsignedInteger('line_subtotal_paise');
            $table->unsignedInteger('line_tax_paise');
            $table->unsignedInteger('line_total_paise');
            $table->timestamps();

            $table->unique(['debit_note_id', 'purchase_invoice_item_id']);
        });

        $this->addCheckConstraint(
            'debit_note_items',
            'debit_note_items_quantity_check',
            'quantity > 0'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('debit_note_items');
    }

    private function addCheckConstraint(string $table, string $name, string $expression): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
            return;
        }

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
    }
};
