<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Services\BookingPricingService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DefaultListingPeakPriceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'listing_price_test', 'database.connections.listing_price_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::purge('listing_price_test');
        Schema::create('system_settings', function (Blueprint $table) { $table->id(); });
        Schema::create('peak_periods', function (Blueprint $table) {
            $table->id();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('discount', 8, 2);
            $table->softDeletes();
        });
        DB::table('peak_periods')->insert(['start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'discount' => 50]);
        session(['rate' => json_encode(['symbol' => '₦', 'iso_code3' => 'NGN', 'rate' => 1500])]);
    }

    public function test_unsearched_listings_use_tonights_rate_in_lagos_even_with_old_search_in_session(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 23:30:00', 'UTC'));
        try {
            session(['check_in_checkout' => '2026-11-15 to 2026-11-16']);
            request()->attributes->set('listing_price_preview_range', BookingPricingService::defaultListingRange());
            $apartment = new Apartment(['price' => 100, 'sale_price' => 80, 'sale_price_expires' => '2027-02-01']);

            $this->assertSame('2026-12-01 to 2026-12-02', BookingPricingService::defaultListingRange());
            $this->assertSame(225000.0, (float) $apartment->converted_price);
            $this->assertSame(225000.0, (float) $apartment->converted_peak_price);
            $this->assertNull($apartment->discounted_price);
            $this->assertSame('2026-11-15 to 2026-11-16', session('check_in_checkout'));

            request()->query->set('check_in_checkout', '2026-11-30 to 2026-12-02');
            $this->assertSame(187500.0, (float) $apartment->converted_price);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_first_night_after_peak_returns_regular_rate(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-31 23:30:00', 'UTC'));
        try {
            request()->attributes->set('listing_price_preview_range', BookingPricingService::defaultListingRange());
            $apartment = new Apartment(['price' => 100]);

            $this->assertSame(150000.0, (float) $apartment->converted_price);
            $this->assertSame(0, $apartment->converted_peak_price);
        } finally {
            Carbon::setTestNow();
        }
    }
}
