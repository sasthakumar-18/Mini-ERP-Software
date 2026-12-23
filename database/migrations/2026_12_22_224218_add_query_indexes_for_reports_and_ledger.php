<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->index(['status', 'invoice_date']);
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->index(['status', 'note_date']);
            $table->index(['sales_invoice_id', 'status']);
        });

        Schema::table('debit_notes', function (Blueprint $table) {
            $table->index(['status', 'note_date']);
            $table->index(['purchase_invoice_id', 'status']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index(['type', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropIndex(['status', 'invoice_date']);
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropIndex(['status', 'note_date']);
            $table->dropIndex(['sales_invoice_id', 'status']);
        });

        Schema::table('debit_notes', function (Blueprint $table) {
            $table->dropIndex(['status', 'note_date']);
            $table->dropIndex(['purchase_invoice_id', 'status']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['type', 'created_at']);
        });
    }
};
