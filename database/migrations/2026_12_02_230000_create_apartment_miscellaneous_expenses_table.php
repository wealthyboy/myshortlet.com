<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $name = 'apartment_miscellaneous_expenses';
        $fields = ['apartment_key', 'expense_date'];
        $index = 'apartment_misc_unit_date_idx';
        if (!Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table) use ($fields, $index) {
                $table->id();
                $table->string('apartment_key', 32);
                $table->date('expense_date');
                $table->string('description');
                $table->decimal('amount', 16, 2);
                $table->timestamps();
                $table->index($fields, $index);
            });
            return;
        }

        // A MySQL create can succeed even if adding the index fails afterward.
        if (!Schema::hasColumns($name, ['id', 'apartment_key', 'expense_date', 'description', 'amount', 'created_at', 'updated_at'])) {
            throw new RuntimeException('The existing apartment expense table does not match the expected schema.');
        }
        foreach (Schema::getConnection()->getDoctrineSchemaManager()->listTableIndexes($name) as $existing) {
            if ($existing->getColumns() === $fields) return;
        }
        Schema::table($name, function (Blueprint $table) use ($fields, $index) {
            $table->index($fields, $index);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartment_miscellaneous_expenses');
    }
};
