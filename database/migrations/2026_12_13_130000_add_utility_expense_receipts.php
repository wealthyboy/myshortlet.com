<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['power_utility_bills', 'power_miscellaneous_expenses'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('receipt_path')->nullable();
                $table->string('receipt_name')->nullable();
                $table->json('receipt_attachments')->nullable();
            });
        }

        // Some deployments already added this column for multiple diesel receipts.
        if (!Schema::hasColumn('power_diesel_purchases', 'receipt_attachments')) {
            Schema::table('power_diesel_purchases', function (Blueprint $table) {
                $table->json('receipt_attachments')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Keep diesel attachments because the column may predate this migration.
        foreach (['power_utility_bills', 'power_miscellaneous_expenses'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['receipt_path', 'receipt_name', 'receipt_attachments']);
            });
        }
    }
};
