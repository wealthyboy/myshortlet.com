<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Reservations\ApartmentBookingsController;
use App\Models\Apartment;
use App\Services\ApartmentBookingTimeline;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApartmentBookingsReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'report_test', 'database.connections.report_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        Carbon::setTestNow(Carbon::parse('2026-12-25 00:20', 'Africa/Lagos'));
        Schema::create('system_settings', function (Blueprint $table) { $table->id(); });
        Schema::create('properties', function (Blueprint $table) { $table->id(); $table->string('name'); $table->softDeletes(); });
        foreach (['guest_users', 'users'] as $relationTable) {
            Schema::create($relationTable, function (Blueprint $table) { $table->id(); $table->softDeletes(); });
        }
        Schema::create('apartments', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->integer('property_id')->nullable();
            $table->boolean('allow')->default(true); $table->softDeletes();
        });
        Schema::create('user_reservations', function (Blueprint $table) {
            $table->id(); $table->string('invoice'); $table->string('status');
            $table->string('ota_name')->nullable(); $table->string('coming_from')->nullable();
            $table->boolean('is_cancelled')->default(false); $table->softDeletes();
        });
        Schema::create('reservations', function (Blueprint $table) {
            $table->id(); $table->integer('user_reservation_id'); $table->integer('apartment_id');
            $table->date('checkin'); $table->date('checkout');
            $table->boolean('is_blocked')->default(false); $table->softDeletes();
        });
        DB::table('apartments')->insert([['id' => 1, 'name' => 'Black Oynx'], ['id' => 2, 'name' => 'Mercury']]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_finds_the_first_gap_and_ignores_cancelled_bookings(): void
    {
        $this->stay(1, 1, '2026-12-24', '2026-12-27');
        $this->stay(2, 1, '2026-12-27', '2026-12-29', true);
        $this->stay(3, 1, '2026-12-28', '2026-12-30');
        $this->stay(4, 1, '2026-12-30', '2027-01-03', false, 'Cancelled');
        $this->stay(5, 1, '2027-01-01', '2027-01-03');
        $this->stay(6, 2, '2026-12-23', '2026-12-25');

        $data = app(ApartmentBookingsController::class)->index(new ApartmentBookingTimeline)->getData();
        $onyx = $data['rows'][0]['summary'];
        $mercury = $data['rows'][1]['summary'];

        $this->assertSame('2026-12-25', $data['today']);
        $this->assertEquals(1, $onyx['current']->id);
        $this->assertSame('2026-12-30', $onyx['freeFrom']);
        $this->assertEquals(3, $onyx['last']->id);
        $this->assertEquals(5, $onyx['next']->id);
        $this->assertNull($mercury['current']);
    }

    public function test_it_shows_only_the_five_most_recent_non_cancelled_stays_for_the_selected_apartment(): void
    {
        foreach (range(1, 6) as $id) {
            $this->stay($id, 1, '2026-12-0'.$id, '2026-12-10');
        }
        $this->stay(7, 1, '2026-12-24', '2026-12-26', true);
        $this->stay(8, 1, '2026-12-24', '2026-12-28', false, 'canceled');
        $this->stay(9, 1, '2026-12-28', '2026-12-30');
        $this->stay(10, 2, '2026-12-24', '2026-12-27');

        $data = app(ApartmentBookingsController::class)->show(Apartment::findOrFail(1), new ApartmentBookingTimeline)->getData();

        $this->assertEquals([6, 5, 4, 3, 2], $data['recent']->modelKeys());
        $this->assertTrue((bool) $data['summary']['current']->is_blocked);
        $this->assertSame('2026-12-26', $data['summary']['freeFrom']);
        $this->assertEquals(9, $data['summary']['next']->id);
        $this->getJson(route('admin.reservations.apartment-bookings.index'))->assertNotFound();
        $this->getJson(route('admin.reservations.apartment-bookings.show', ['apartment' => 1]))->assertNotFound();
    }

    public function test_expedia_stay_is_visible_before_checkin_without_displacing_booking_history(): void
    {
        $this->stay(1, 1, '2026-12-26', '2026-12-29');
        DB::table('user_reservations')->where('id', 1)->update(['invoice' => 'EXP-TEST', 'ota_name' => 'Expedia']);
        $this->stay(2, 1, '2026-12-29', '2026-12-30', true);
        $this->stay(3, 1, '2026-12-27', '2026-12-29', false, 'cancelled');
        $this->stay(4, 1, '2026-12-30', '2027-01-02');
        $this->stay(5, 2, '2026-12-26', '2026-12-28');
        $this->stay(6, 1, '2026-12-22', '2026-12-25');

        $controller = app(ApartmentBookingsController::class);
        $apartment = Apartment::findOrFail(1);
        $timeline = new ApartmentBookingTimeline;
        $data = $controller->show($apartment, $timeline)->getData();

        $this->assertEquals([1, 4], $data['upcoming']->modelKeys());
        $this->assertSame('Expedia', $data['upcoming']->first()->user_reservation->ota_name);
        $this->assertSame('EXP-TEST', $data['upcoming']->first()->user_reservation->invoice);
        $this->assertEquals([6], $data['recent']->modelKeys());

        Carbon::setTestNow(Carbon::parse('2026-12-26 00:20', 'Africa/Lagos'));
        $data = $controller->show($apartment, $timeline)->getData();
        $this->assertEquals([4], $data['upcoming']->modelKeys());
        $this->assertEquals([1, 6], $data['recent']->modelKeys());
    }

    private function stay(int $id, int $apartment, string $start, string $end, bool $blocked = false, string $status = 'confirmed'): void
    {
        DB::table('user_reservations')->insert(['id' => $id, 'invoice' => 'AVM-'.$id, 'status' => $status]);
        DB::table('reservations')->insert([
            'id' => $id, 'apartment_id' => $apartment, 'user_reservation_id' => $id,
            'checkin' => $start, 'checkout' => $end, 'is_blocked' => $blocked,
        ]);
    }
}
