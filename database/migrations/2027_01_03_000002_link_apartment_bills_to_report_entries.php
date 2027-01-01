<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
class LinkApartmentBillsToReportEntries extends Migration
{
    public function up() {
        foreach (['power_estimated_utility_bills','service_charge_transactions'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedBigInteger('apartment_bill_id')->nullable()->unique();
            });
        }
    }
    public function down() {
        foreach (['power_estimated_utility_bills','service_charge_transactions'] as $name) {
            Schema::table($name, function (Blueprint $table) { $table->dropColumn('apartment_bill_id'); });
        }
    }
}
