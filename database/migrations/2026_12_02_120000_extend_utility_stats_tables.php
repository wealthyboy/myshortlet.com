<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ExtendUtilityStatsTables extends Migration
{
    public function up()
    {
        Schema::table('power_diesel_purchases', function (Blueprint $table) {
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
        });
        Schema::create('power_miscellaneous_expenses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->date('expense_date')->index();
            $table->string('description');
            $table->decimal('amount',16,2);
            $table->timestamps();
        });
    }
    public function down()
    {
        Schema::dropIfExists('power_miscellaneous_expenses');
        Schema::table('power_diesel_purchases', function (Blueprint $table) {
            $table->dropColumn(['receipt_path','receipt_name']);
        });
    }
}
