<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePowerSavedReportsTable extends Migration
{
    public function up()
    {
        Schema::create('power_saved_reports', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title');
            $table->string('scope', 30)->index();
            $table->string('unit', 100)->nullable()->index();
            $table->date('start_date')->index();
            $table->date('end_date')->index();
            $table->unsignedInteger('transaction_count')->default(0);
            $table->decimal('electricity_vended', 18, 2)->default(0);
            $table->decimal('electricity_cost', 18, 2)->default(0);
            $table->decimal('diesel_total', 18, 2)->default(0);
            $table->decimal('misc_total', 18, 2)->default(0);
            $table->decimal('bill_total', 18, 2)->default(0);
            $table->string('file_path', 255);
            $table->timestamps();
        });
    }
    public function down()
    {
        Schema::dropIfExists('power_saved_reports');
    }
}
