<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        Schema::table('power_saved_reports', function (Blueprint $table) {
            $table->json('yearly_summary')->nullable();
        });
    }

    public function down()
    {
        Schema::table('power_saved_reports', function (Blueprint $table) {
            $table->dropColumn('yearly_summary');
        });
    }
};
