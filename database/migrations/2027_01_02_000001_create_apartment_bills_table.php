<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateApartmentBillsTable extends Migration
{
    public function up()
    {
        Schema::create('apartment_bills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('apartment_id')->index();
            $table->string('apartment_name');
            $table->string('recipient_name');
            $table->string('recipient_email')->nullable();
            $table->string('charge_type');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('currency', 3)->default('NGN');
            $table->json('items');
            $table->unsignedBigInteger('total_minor');
            $table->string('email_status')->default('not_sent');
            $table->string('sent_to')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('apartment_bills');
    }
}
