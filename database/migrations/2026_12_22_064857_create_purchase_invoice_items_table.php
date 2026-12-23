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
        Schema::create('purchase_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('product_code');
            $table->string('product_name');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_cost_paise');
            $table->decimal('tax_percent', 5, 2);
            $table->unsignedInteger('line_subtotal_paise');
            $table->unsignedInteger('line_tax_paise');
            $table->unsignedInteger('line_total_paise');
            $table->timestamps();

            $table->unique(['purchase_invoice_id', 'product_id']);
        });

        $this->addCheckConstraint(
            'purchase_invoice_items',
            'purchase_invoice_items_quantity_check',
            'quantity > 0'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_invoice_items');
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
