<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAvmLettersTables extends Migration
{
    public function up()
    {
        Schema::create('letterhead_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('company_name');
            $table->text('address')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('signer_name')->nullable();
            $table->string('signer_title')->nullable();
            $table->string('letterhead_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('stamp_path')->nullable();
            $table->unsignedSmallInteger('top_mm')->default(52);
            $table->unsignedSmallInteger('bottom_mm')->default(32);
            $table->unsignedSmallInteger('side_mm')->default(17);
            $table->timestamps();
        });
        Schema::create('official_letters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->date('date');
            $table->text('recipient');
            $table->string('subject');
            $table->mediumText('body');
            $table->string('closing')->default('Yours faithfully,');
            $table->string('signer_name')->nullable();
            $table->string('signer_title')->nullable();
            $table->boolean('show_signature')->default(true);
            $table->boolean('show_stamp')->default(true);
            $table->json('branding');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('official_letters');
        Schema::dropIfExists('letterhead_settings');
    }
}
