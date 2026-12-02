<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('apartment_miscellaneous_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('apartment_key', 32);
            $table->date('expense_date');
            $table->string('description');
            $table->decimal('amount', 16, 2);
            $table->timestamps();
            $table->index(['apartment_key', 'expense_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartment_miscellaneous_expenses');
    }
};
