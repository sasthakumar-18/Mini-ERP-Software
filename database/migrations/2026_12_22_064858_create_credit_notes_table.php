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
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('note_number')->unique();
            $table->foreignId('sales_invoice_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->string('status');
            $table->date('note_date');
            $table->string('reason', 255);
            $table->unsignedInteger('subtotal_paise');
            $table->unsignedInteger('tax_paise');
            $table->integer('round_off_paise');
            $table->unsignedInteger('total_paise');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
    }
};
