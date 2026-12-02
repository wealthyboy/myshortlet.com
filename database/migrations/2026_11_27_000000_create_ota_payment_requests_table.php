<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOtaPaymentRequestsTable extends Migration
{
    public function up()
    {
        Schema::create('ota_payment_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_reservation_id')->unique();
            $t->uuid('reference')->unique();
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3);
            $t->string('email', 191);
            $t->string('status')->default('pending');
            $t->timestamp('expires_at')->index();
            $t->timestamp('paid_at')->nullable();
            $t->text('authorization_url')->nullable();
            $t->timestamps();
        });
    }

    public function down() { Schema::dropIfExists('ota_payment_requests'); }
}
