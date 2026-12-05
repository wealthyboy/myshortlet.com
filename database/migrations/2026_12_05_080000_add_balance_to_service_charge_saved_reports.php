<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up() { Schema::table('service_charge_saved_reports', function (Blueprint $table) { $table->decimal('outstanding_balance',20,2)->nullable(); }); }
    public function down() { Schema::table('service_charge_saved_reports', function (Blueprint $table) { $table->dropColumn('outstanding_balance'); }); }
};
