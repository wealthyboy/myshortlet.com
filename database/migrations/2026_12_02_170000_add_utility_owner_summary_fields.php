<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('power_utility_bills', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->date('bill_date')->index();
            $table->decimal('amount', 16, 2);
            $table->string('description')->nullable();
            $table->timestamps();
        });
        Schema::table('power_miscellaneous_expenses', function (Blueprint $table) {
            $table->string('category', 40)->default('other');
        });
    }
    public function down(): void {
        Schema::table('power_miscellaneous_expenses', function (Blueprint $table) { $table->dropColumn('category'); });
        Schema::dropIfExists('power_utility_bills');
    }
};
