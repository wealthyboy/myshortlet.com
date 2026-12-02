<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateServiceChargeTables extends Migration
{
    public function up()
    {
        Schema::create('service_charge_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transid', 64)->unique();
            $table->string('acctid', 100);
            $table->string('apartment_key', 100);
            $table->text('description');
            $table->decimal('credit', 18, 2);
            $table->decimal('debit', 18, 2);
            $table->decimal('balance', 18, 2);
            $table->string('inputedby', 255)->nullable();
            $table->dateTime('tstamp')->index();
            $table->json('raw_record');
            $table->timestamps();
            $table->index(['apartment_key', 'tstamp']);
        });
        Schema::create('service_charge_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->index();
            $table->string('mode', 20);
            $table->text('message')->nullable();
            $table->unsignedInteger('records_seen')->default(0);
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
        });
        Schema::create('service_charge_saved_reports', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('scope', 20);
            $table->string('unit', 100)->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('transaction_count');
            $table->decimal('total_billed', 20, 2);
            $table->decimal('payments_received', 20, 2);
            $table->decimal('net_movement', 20, 2);
            $table->string('file_path');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('service_charge_saved_reports');
        Schema::dropIfExists('service_charge_sync_runs');
        Schema::dropIfExists('service_charge_transactions');
    }
}
