<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('power_monthly_report_locks', function (Blueprint $table) {
            $table->string('scope', 30);
            $table->string('unit', 100);
            $table->primary(['scope', 'unit']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('power_monthly_report_locks');
    }
};
