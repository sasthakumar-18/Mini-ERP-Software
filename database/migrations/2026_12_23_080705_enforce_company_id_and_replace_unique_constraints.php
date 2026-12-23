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
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->companyTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->nullable(false)->change();
            });
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->unique(['company_id', 'code']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->unique(['company_id', 'email']);
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->unique(['company_id', 'email']);
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropUnique(['invoice_number']);
            $table->dropUnique(['idempotency_key']);
            $table->unique(['company_id', 'invoice_number']);
            $table->unique(['company_id', 'idempotency_key']);
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropUnique(['invoice_number']);
            $table->dropUnique(['vendor_id', 'vendor_bill_number']);
            $table->unique(['company_id', 'invoice_number']);
            $table->unique(['company_id', 'vendor_id', 'vendor_bill_number']);
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropUnique(['note_number']);
            $table->unique(['company_id', 'note_number']);
        });

        Schema::table('debit_notes', function (Blueprint $table) {
            $table->dropUnique(['note_number']);
            $table->unique(['company_id', 'note_number']);
        });

        Schema::table('number_sequences', function (Blueprint $table) {
            $table->dropUnique(['type', 'year']);
            $table->unique(['company_id', 'type', 'year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('number_sequences', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'type', 'year']);
            $table->unique(['type', 'year']);
        });

        Schema::table('debit_notes', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'note_number']);
            $table->unique(['note_number']);
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'note_number']);
            $table->unique(['note_number']);
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'invoice_number']);
            $table->dropUnique(['company_id', 'vendor_id', 'vendor_bill_number']);
            $table->unique(['invoice_number']);
            $table->unique(['vendor_id', 'vendor_bill_number']);
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'invoice_number']);
            $table->dropUnique(['company_id', 'idempotency_key']);
            $table->unique(['invoice_number']);
            $table->unique(['idempotency_key']);
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'email']);
            $table->unique(['email']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'email']);
            $table->unique(['email']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'code']);
            $table->unique(['code']);
        });

        foreach ($this->companyTables as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->nullable()->change();
            });
        }
    }
};
