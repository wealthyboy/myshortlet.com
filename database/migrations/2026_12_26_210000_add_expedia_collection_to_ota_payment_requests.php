<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddExpediaCollectionToOtaPaymentRequests extends Migration
{
    public function up()
    {
        Schema::table('ota_payment_requests', function (Blueprint $table) {
            $table->string('collection_type', 20)->default('hotel');
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->uuid('booking_revision')->nullable();
            $table->string('ota_reference', 255)->nullable();
        });
    }

    public function down()
    {
        Schema::table('ota_payment_requests', function (Blueprint $table) {
            $table->dropColumn(['collection_type', 'issued_by', 'booking_revision', 'ota_reference']);
        });
    }
}
