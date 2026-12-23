<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $companyTables = [
        'products',
        'customers',
        'vendors',
        'sales_invoices',
        'sales_invoice_items',
        'purchase_invoices',
        'purchase_invoice_items',
        'credit_notes',
        'credit_note_items',
        'debit_notes',
        'debit_note_items',
        'payments',
        'stock_movements',
        'number_sequences',
    ];

    /**
     * @var list<string>
     */
    private array $tablesWithExistingCreatedBy = [
        'sales_invoices',
        'purchase_invoices',
        'credit_notes',
        'debit_notes',
        'payments',
        'stock_movements',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->companyTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('company_id')
                    ->nullable()
                    ->after('id')
                    ->constrained()
                    ->restrictOnDelete();
            });
        }

        foreach (['products', 'customers', 'vendors'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            });
        }

        foreach (['sales_invoices', 'purchase_invoices', 'credit_notes', 'debit_notes'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            });
        }

        foreach ($this->tablesWithExistingCreatedBy as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->tablesWithExistingCreatedBy as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropForeign(['created_by']);
            });
        }

        foreach (['sales_invoices', 'purchase_invoices', 'credit_notes', 'debit_notes'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('updated_by');
            });
        }

        foreach (['products', 'customers', 'vendors'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('created_by');
                $table->dropConstrainedForeignId('updated_by');
            });
        }

        foreach ($this->companyTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('company_id');
            });
        }
    }
};
