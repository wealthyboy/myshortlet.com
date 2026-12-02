<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePowerStatsTables extends Migration
{
    public function up()
    {
        Schema::create('power_meters', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('meter_number')->nullable()->unique();
            $table->string('account')->nullable();
            $table->string('external_label')->unique();
            $table->string('unit_name')->nullable();
            $table->string('unit_type')->default('apartment');
            $table->timestamps();
        });
        Schema::create('power_transactions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('source_key', 64)->unique();
            $table->unsignedBigInteger('power_meter_id')->nullable()->index();
            $table->string('account')->nullable();
            $table->string('meter_number')->nullable()->index();
            $table->string('external_label')->nullable()->index();
            $table->decimal('amount', 16, 2)->nullable();
            $table->decimal('cost', 16, 2)->nullable();
            $table->decimal('tariff', 16, 4)->nullable();
            $table->decimal('kwh', 16, 4)->nullable();
            $table->dateTime('token_date')->nullable()->index();
            $table->string('payment_ref')->nullable()->index();
            $table->text('token')->nullable();
            $table->string('token_reference')->nullable();
            $table->json('raw_fields')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
        });
        Schema::create('power_diesel_purchases', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->date('purchase_date');
            $table->decimal('litres', 14, 2)->nullable();
            $table->decimal('total_cost', 16, 2);
            $table->string('supplier')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('power_sync_runs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('status')->default('running');
            $table->string('mode')->default('manual');
            $table->unsignedInteger('records_seen')->default(0);
            $table->unsignedInteger('records_saved')->default(0);
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }
    public function down()
    {
        Schema::dropIfExists('power_sync_runs');
        Schema::dropIfExists('power_diesel_purchases');
        Schema::dropIfExists('power_transactions');
        Schema::dropIfExists('power_meters');
    }
}
