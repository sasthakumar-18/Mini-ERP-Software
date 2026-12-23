<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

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
        $companyId = $this->defaultCompanyId();

        foreach ($this->companyTables as $tableName) {
            DB::table($tableName)
                ->whereNull('company_id')
                ->update(['company_id' => $companyId]);
        }

        $now = now();

        foreach (DB::table('users')->orderBy('id')->pluck('id') as $userId) {
            $alreadyAssigned = DB::table('company_user')
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->exists();

            if ($alreadyAssigned) {
                continue;
            }

            DB::table('company_user')->insert([
                'company_id' => $companyId,
                'user_id' => $userId,
                'role' => 'admin',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $companyId = DB::table('companies')->where('code', 'DEFAULT')->value('id');

        if ($companyId === null) {
            return;
        }

        DB::table('company_user')->where('company_id', $companyId)->delete();

        foreach ($this->companyTables as $tableName) {
            DB::table($tableName)
                ->where('company_id', $companyId)
                ->update(['company_id' => null]);
        }

        DB::table('companies')->where('id', $companyId)->delete();
    }

    private function defaultCompanyId(): int
    {
        $existingId = DB::table('companies')->where('code', 'DEFAULT')->value('id');

        if ($existingId !== null) {
            return (int) $existingId;
        }

        $now = now();

        return (int) DB::table('companies')->insertGetId([
            'name' => 'Default Company',
            'code' => 'DEFAULT',
            'gstin' => null,
            'address' => null,
            'phone' => null,
            'email' => null,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
