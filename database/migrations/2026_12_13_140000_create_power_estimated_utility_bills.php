<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('power_estimated_utility_bills', function (Blueprint $table) {
            $table->id();
            $table->date('bill_date')->index();
            $table->decimal('amount', 15, 2);
            $table->string('description')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->text('receipt_attachments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('power_estimated_utility_bills');
    }
};
