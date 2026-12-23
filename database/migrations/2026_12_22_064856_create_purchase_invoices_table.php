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
        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->unique();
            $table->foreignId('vendor_id')->constrained();
            $table->string('vendor_bill_number', 50)->nullable();
            $table->string('status');
            $table->date('invoice_date');
            $table->unsignedInteger('subtotal_paise');
            $table->unsignedInteger('tax_paise');
            $table->integer('round_off_paise');
            $table->unsignedInteger('grand_total_paise');
            $table->string('payment_status');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['vendor_id', 'vendor_bill_number']);
            $table->index(['vendor_id', 'invoice_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_invoices');
    }
};
