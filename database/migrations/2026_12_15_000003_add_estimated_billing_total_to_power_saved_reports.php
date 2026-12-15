<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('power_saved_reports', function (Blueprint $table) {
            $table->decimal('estimated_billing_total', 18, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('power_saved_reports', function (Blueprint $table) {
            $table->dropColumn('estimated_billing_total');
        });
    }
};
