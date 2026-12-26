<?php

namespace Tests\Feature;

use App\Http\Middleware\Admin;
use App\Jobs\NotifyChannexProReservationEvent;
use App\Models\Property;
use App\Models\OtaPaymentRequest;
use App\Services\ChannexPro\HotelCollectPayments;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use App\Models\Reservation;
use App\Models\UserReservation;
use App\Services\ChannexPro\AriExportService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChannexProReservationReceiverTest extends TestCase
{
    private string $booking;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'ota_receiver_test',
            'database.connections.ota_receiver_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'services.channexpro.shared_token' => 'cp-test', 'services.channexpro.reservations_enabled' => true,
            'services.channexpro.events_enabled' => true]);
        DB::purge('ota_receiver_test');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Bus::fake(); Mail::fake();
        Schema::create('system_settings', function (Blueprint $t) { $t->id(); });
        Schema::create('properties', function (Blueprint $t) {
            $t->id(); $t->boolean('allow')->default(true); $t->text('distribution_profile')->nullable(); $t->softDeletes();
        });
        Schema::create('apartments', function (Blueprint $t) {
            $t->id(); $t->integer('property_id'); $t->integer('quantity')->default(1); $t->string('name')->default('Apartment');
            $t->decimal('price', 16, 2)->default(100); $t->boolean('allow')->default(true); $t->softDeletes();
        });
        Schema::create('guest_users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('last_name'); $t->string('email');
            $t->string('phone_number')->nullable(); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('user_reservations', function (Blueprint $t) {
            $t->id(); $t->integer('property_id'); $t->integer('guest_user_id')->nullable();
            foreach (['invoice', 'coming_from', 'payment_type', 'ota_name', 'currency', 'currency_code',
                'external_id', 'status', 'checkin', 'checkout', 'pricing_snapshot', 'channex_last_revision_id', 'channex_last_revision_at'] as $field) {
                $t->text($field)->nullable();
            }
            $t->decimal('total', 16, 2)->nullable(); $t->decimal('original_amount', 16, 2)->nullable();
            $t->integer('user_id')->nullable(); $t->integer('length_of_stay')->nullable(); $t->string('ip')->nullable();
            $t->boolean('is_cancelled')->default(false); $t->boolean('checked')->default(false); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('reservations', function (Blueprint $t) {
            $t->id(); $t->integer('user_reservation_id'); $t->integer('apartment_id'); $t->integer('property_id');
            $t->integer('quantity'); $t->decimal('price', 16, 2); $t->decimal('sale_price', 16, 2)->nullable();
            $t->string('currency')->nullable(); $t->string('currency_code')->nullable();
            $t->decimal('rate', 16, 6)->nullable(); $t->text('pricing_snapshot')->nullable(); $t->string('checkin'); $t->string('checkout');
            $t->integer('length_of_stay'); $t->boolean('is_blocked')->default(false); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('apartment_daily_rates', function (Blueprint $t) {
            $t->id(); $t->integer('apartment_id'); $t->integer('channex_rate_plan_id')->nullable(); $t->date('date');
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('channex_rate_plans', function (Blueprint $t) {
            $t->id(); $t->integer('apartment_id'); $t->boolean('is_active')->default(true);
            $t->boolean('is_default')->default(true); $t->string('name'); $t->softDeletes();
        });
        require_once database_path('migrations/2026_10_23_150000_create_channexpro_booking_receipts_table.php');
        (new \CreateChannexproBookingReceiptsTable)->up();
        require_once database_path('migrations/2026_11_27_000000_create_ota_payment_requests_table.php');
        (new \CreateOtaPaymentRequestsTable)->up();
        require_once database_path('migrations/2026_12_26_210000_add_expedia_collection_to_ota_payment_requests.php');
        (new \AddExpediaCollectionToOtaPaymentRequests)->up();
        config(['services.paystack.public_key' => 'pk_test_local']);
        config(['services.paystack.expedia_payouts' => ['EXP-123' => [
            'currency' => 'USD', 'amount_minor' => 18932, 'check_in' => '2026-11-01', 'check_out' => '2026-11-03',
        ]] + config('services.paystack.expedia_payouts', [])]);
        config(['services.paystack.secret_key' => 'sk_test_local', 'services.paystack.hotel_collect_currencies' => ['NGN', 'USD']]);
        app('events')->forget('composing: *');
        app('events')->forget('composing: admin.*');
        DB::table('properties')->insert([['id' => 20, 'allow' => true], ['id' => 21, 'allow' => true]]);
        DB::table('apartments')->insert([['id' => 58, 'property_id' => 20], ['id' => 59, 'property_id' => 21]]);
        $this->booking = (string) Str::uuid();
    }

    private function payload(array $changes = []): array
    {
        return array_replace([
            'schema' => 'channexpro.channel-reservation.v1', 'revision_id' => (string) Str::uuid(),
            'revision_at' => '2026-10-23T15:00:00.123456Z', 'booking_id' => $this->booking,
            'property_id' => '20', 'reference' => 'EXP-123', 'ota_name' => 'Expedia', 'status' => 'new',
            'currency' => 'USD', 'amount' => 200, 'check_in' => '2026-11-01', 'check_out' => '2026-11-03',
            'guest' => ['first_name' => 'Test', 'last_name' => 'Guest', 'email' => 'guest@example.test', 'phone' => null],
            'rooms' => [['room_type_id' => '58', 'rate_plan_id' => 'standard:58', 'quantity' => 1,
                'amount' => 200, 'check_in' => '2026-11-01', 'check_out' => '2026-11-03']],
        ], $changes);
    }

    private function receive(array $data)
    {
        return $this->postJson('/api/channexpro/reservations', $data, ['Authorization' => 'Bearer cp-test']);
    }

    private function availability(string $date): int
    {
        $data = app(AriExportService::class)->export(Property::findOrFail(20), Carbon::parse($date), Carbon::parse($date));
        return (int) $data['availability'][0]['availability'];
    }

    private function expediaStaff(string $role = 'Super User'): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $staff = new \App\Models\User(['email' => 'finance@example.test']);
        $staff->id = 8;
        $staff->setRelation('users_permission', (object) ['permission' => (object) ['name' => $role]]);
        $this->actingAs($staff);
    }

    private function expediaForm(UserReservation $stay): array
    {
        return ['expedia_reference' => $stay->invoice, 'amount_minor' => 18932, 'currency' => 'USD',
            'revision' => $stay->channex_last_revision_id, 'confirmed' => 1];
    }

    public function test_expedia_link_is_visible_on_older_bookings_without_a_payment_request(): void
    {
        $this->receive($this->payload())->assertOk();
        $stay = UserReservation::firstOrFail();
        $stay->channex_last_revision_id = null;
        $this->expediaStaff('Staff');
        $html = app('view.engine.resolver')->resolve('blade')->get(
            resource_path('views/admin/reservations/hotel-collect.blade.php'), ['booking' => $stay]
        );
        $this->assertStringContainsString(route('admin.reservations.expedia-collect', $stay->id), $html);
        $this->assertStringContainsString('Expedia Collect', $html);
        $this->assertStringNotContainsString('Hotel Collect · Verify', $html);
        $this->assertStringNotContainsString('Check Expedia Collect', $html);
    }

    public function test_expedia_summary_prefills_the_verified_payout(): void
    {
        Http::fake();
        $this->receive($this->payload(['payment_collect' => 'ota']))->assertOk();
        $this->expediaStaff();
        $stay = UserReservation::firstOrFail();
        $path = route('admin.reservations.expedia-collect', $stay->id);
        $this->get($path)->assertOk()->assertSee('Booking summary')->assertSee('Test Guest')
            ->assertSee('Apartment')->assertSee('USD 189.32')->assertSee('Pay with Paystack')
            ->assertSee('name="payout"', false)->assertSee('max="189.32"', false)->assertSee('value="189.32"', false);
        $this->assertSame(0, OtaPaymentRequest::count());
        config(['services.paystack.expedia_payouts.EXP-123.check_in' => '2026-11-02']);
        $this->get($path)->assertOk()->assertDontSee('Pay with Paystack')->assertDontSee('window.prompt', false);
        $this->post(route('admin.reservations.expedia-checkout', $stay->id), $this->expediaForm($stay))->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_expedia_charge_can_be_lowered_once_before_checkout(): void
    {
        Http::fake();
        $this->receive($this->payload(['payment_collect' => 'ota']))->assertOk();
        $this->expediaStaff('Staff');
        $stay = UserReservation::firstOrFail();
        $path = route('admin.reservations.expedia-checkout', $stay->id);
        $form = $this->expediaForm($stay);
        $this->postJson($path, $form + ['payout' => '189.33'])->assertStatus(409);
        $this->postJson($path, $form + ['payout' => '0'])->assertStatus(422);
        $this->postJson($path, $form + ['payout' => '1.005'])->assertStatus(422);
        $this->assertSame(0, OtaPaymentRequest::count());
        $this->postJson($path, $form + ['payout' => '155.06'])->assertOk()->assertJsonPath('inline.amount', 15506);
        $this->assertSame(15506, OtaPaymentRequest::firstOrFail()->amount_minor);
        $this->assertEquals(200, $stay->fresh()->total);
        $this->get(route('admin.reservations.expedia-collect', $stay->id))->assertOk()
            ->assertSee('value="155.06"', false)->assertDontSee('value="155.06" readonly', false);
        $form['amount_minor'] = 15506;
        $this->postJson($path, $form + ['payout' => '100.00'])->assertStatus(409);
        $this->assertSame(1, OtaPaymentRequest::count());
    }

    public function test_expedia_retry_can_lower_an_abandoned_payment_but_not_a_paid_one(): void
    {
        $this->receive($this->payload(['payment_collect' => 'ota']))->assertOk();
        $this->expediaStaff('Staff');
        $stay = UserReservation::firstOrFail();
        $path = route('admin.reservations.expedia-checkout', $stay->id);
        $form = $this->expediaForm($stay);
        $first = $this->postJson($path, $form)->assertOk()->json('inline.reference');
        $transaction = ['reference' => $first, 'amount' => 18932, 'currency' => 'USD'];
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::sequence()
            ->push(['status' => true, 'data' => $transaction + ['status' => 'pending']])
            ->push(['status' => true, 'data' => $transaction + ['status' => 'success']])
            ->push(['status' => true, 'data' => $transaction + ['status' => 'abandoned']])]);
        $this->postJson($path, $form + ['payout' => '150.00'])->assertStatus(409);
        $this->postJson($path, $form + ['payout' => '150.00'])->assertStatus(409);
        $this->assertSame(18932, OtaPaymentRequest::firstOrFail()->amount_minor);
        $retry = $this->postJson($path, $form + ['payout' => '150.00'])->assertOk()->assertJsonPath('inline.amount', 15000);
        $this->assertNotSame($first, $retry->json('inline.reference'));
        $this->assertSame($first, data_get($stay->fresh()->pricing_snapshot, 'expedia_attempts.0.reference'));
        $this->assertSame(1, OtaPaymentRequest::count());
    }

    public function test_expedia_retry_before_paystack_creation_reuses_one_reference(): void
    {
        $this->receive($this->payload(['payment_collect' => 'ota']))->assertOk();
        $this->expediaStaff('Staff');
        $stay = UserReservation::firstOrFail();
        $path = route('admin.reservations.expedia-checkout', $stay->id);
        $first = $this->postJson($path, $this->expediaForm($stay))->assertOk()->json('inline.reference');
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response([
            'status' => false, 'message' => 'Transaction reference not found',
        ], 404)]);
        $this->postJson($path, $this->expediaForm($stay) + ['payout' => '100.50'])->assertOk()
            ->assertJsonPath('inline.reference', $first)->assertJsonPath('inline.amount', 10050);
        $this->assertSame(1, OtaPaymentRequest::count());
    }

    public function test_expedia_checkout_rejects_inconsistent_booking_details(): void
    {
        Http::fake();
        $this->receive($this->payload(['payment_collect' => 'ota']))->assertOk();
        $stay = UserReservation::firstOrFail();
        $path = route('admin.reservations.expedia-checkout', $stay->id);
        $this->expediaStaff('Staff');
        $this->postJson($path, array_replace($this->expediaForm($stay), ['confirmed' => 0]))->assertStatus(422);
        $this->postJson($path, array_replace($this->expediaForm($stay), ['payout' => '200.01']))->assertStatus(409);
        $this->post($path, array_replace($this->expediaForm($stay), ['amount_minor' => 20000]))->assertStatus(409);
        $this->post($path, array_replace($this->expediaForm($stay), ['expedia_reference' => 'EXP-99']))->assertStatus(409);
        $this->post($path, array_replace($this->expediaForm($stay), ['currency' => 'NGN']))->assertStatus(409);
        $this->post($path, array_replace($this->expediaForm($stay), ['revision' => (string) Str::uuid()]))->assertStatus(409);
        $this->assertSame(0, OtaPaymentRequest::count());
        Http::assertNothingSent();
    }

    public function test_expedia_inline_checkout_without_secret_or_staff_email_remains_unverified(): void
    {
        Http::fake();
        config(['services.paystack.secret_key' => null]);
        $this->receive($this->payload(['payment_collect' => 'ota']))->assertOk();
        $this->expediaStaff('Staff');
        auth()->user()->email = null;
        $stay = UserReservation::firstOrFail();
        $this->get(route('admin.reservations.expedia-collect', $stay->id))->assertOk()
            ->assertSee('Pay with Paystack')->assertDontSee('Paystack is not configured')->assertDontSee('disabled class=', false);
        $response = $this->postJson(route('admin.reservations.expedia-checkout', $stay->id), $this->expediaForm($stay));
        $response->assertOk()->assertJsonPath('inline.key', 'pk_test_local')
            ->assertJsonPath('inline.email', 'payments@avenuemontaigne.ng')
            ->assertJsonPath('inline.amount', 18932)->assertJsonPath('inline.currency', 'USD');
        $this->get($response->json('return_url'))->assertRedirect()->assertSessionHas('payment_status', 'unconfirmed');
        $this->assertSame('pending', OtaPaymentRequest::firstOrFail()->status);
        $this->assertNull(data_get($stay->fresh()->pricing_snapshot, 'expedia_collect'));
        Http::assertNothingSent();
    }

    public function test_expedia_virtual_card_opens_directly_for_verified_booking(): void
    {
        Http::fake();
        $this->receive($this->payload(['reference' => 'EXP-2629491200', 'amount' => 1720.32,
            'check_in' => '2026-12-26', 'check_out' => '2026-12-29']))->assertOk();
        $this->expediaStaff('Staff');
        $stay = UserReservation::firstOrFail();
        $path = route('admin.reservations.expedia-checkout', $stay->id);
        $this->get(route('admin.reservations.expedia-collect', $stay->id))->assertOk()
            ->assertSee('Pay with Paystack')->assertSee('USD 1,720.32')->assertDontSee('window.prompt', false);
        $form = array_replace($this->expediaForm($stay), ['amount_minor' => 172032]);
        $this->postJson($path, $form)->assertOk()->assertJsonPath('inline.amount', 172032)
            ->assertJsonPath('inline.channels', ['card'])->assertJsonPath('inline.key', 'pk_test_local');
        $this->postJson($path, array_replace($form, ['amount_minor' => 172000]))->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_expedia_checkout_uses_confirmed_payout_and_never_guest_checkout(): void
    {
        $this->receive($this->payload(['payment_collect' => 'ota']))->assertOk();
        $stay = UserReservation::firstOrFail();
        $this->expediaStaff('Staff');
        $url = 'https://checkout.paystack.com/expedia-test';
        Http::fake(function ($request) use ($url) {
            $payment = OtaPaymentRequest::firstOrFail();
            return Http::response(['status' => true, 'data' => ['reference' => $payment->reference,
                'authorization_url' => $url, 'access_code' => 'test-access', 'status' => 'success', 'currency' => 'USD', 'amount' => 18932]]);
        });
        $path = route('admin.reservations.expedia-checkout', $stay->id);
        $form = $this->expediaForm($stay);
        unset($form['confirmed']);
        $response = $this->postJson($path, $form)->assertOk()->assertJsonPath('inline.amount', 18932)
            ->assertJsonPath('inline.email', 'finance@example.test')->assertJsonPath('inline.metadata.expedia_collect', true);
        $this->postJson($path, $form)->assertOk()->assertJsonPath('inline.reference', $response->json('inline.reference'));
        $this->post($path, array_replace($this->expediaForm($stay), ['amount_minor' => 19900]))->assertStatus(409);
        $payment = OtaPaymentRequest::firstOrFail();
        $this->get(app(HotelCollectPayments::class)->link($payment))->assertForbidden();
        $callback = $response->json('return_url');
        $this->get($callback)->assertRedirect(route('admin.reservations.expedia-collect', $stay->id));
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(18932, data_get($stay->fresh()->pricing_snapshot, 'expedia_collect.amount_minor'));
        $this->assertNull(data_get($stay->fresh()->pricing_snapshot, 'hotel_collect'));
        $this->assertFalse((bool) $stay->fresh()->checked);
        $this->post($path, $this->expediaForm($stay))->assertStatus(409);
        Http::assertSentCount(1);
    }

    public function test_expedia_collect_rejects_hotel_collect_and_invalidates_on_revision(): void
    {
        $this->expediaStaff();
        $this->receive($this->payload(['payment_collect' => 'property']))->assertOk();
        $stay = UserReservation::firstOrFail();
        $this->post(route('admin.reservations.expedia-checkout', $stay->id), $this->expediaForm($stay))->assertForbidden();
        $this->booking = (string) Str::uuid();
        $this->receive($this->payload(['payment_collect' => 'ota']))->assertOk();
        $stay = UserReservation::where('external_id', $this->booking)->firstOrFail();
        $payment = app(\App\Services\ChannexPro\ExpediaCollectPayments::class)
            ->prepare($stay, $this->expediaForm($stay), 8, 'finance@example.test');
        $this->receive($this->payload(['payment_collect' => 'ota', 'status' => 'modified', 'revision_at' => '2026-10-23T16:00:00Z']))->assertOk();
        $this->assertSame('void', $payment->fresh()->status);
        $data = ['reference' => $payment->reference, 'status' => 'success', 'currency' => 'USD', 'amount' => 18932,
            'metadata' => ['expedia_collect' => true]];
        $body = json_encode(['event' => 'charge.success', 'data' => $data]);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_local')];
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $data])]);
        $this->call('POST', '/webhook/payment', [], [], [], $headers, $body)->assertOk()->assertJson(['status' => 'reconciliation_required']);
        $this->assertNull(data_get($stay->fresh()->pricing_snapshot, 'expedia_collect'));
    }

    private function hotelCollect(): OtaPaymentRequest
    {
        DB::table('properties')->where('id', 20)->update(['distribution_profile' => json_encode(['hotel_collect_enabled' => true])]);
        $data = $this->payload(['payment_collect' => 'property', 'amount' => 200.45]);
        $this->receive($data)->assertOk();
        $this->receive($data)->assertOk();
        $this->assertSame(1, OtaPaymentRequest::count());
        return OtaPaymentRequest::firstOrFail();
    }

    public function test_hotel_collect_is_enabled_by_default_but_respects_opt_out_and_ota_collect(): void
    {
        Http::fake();
        DB::table('properties')->where('id', 20)->update(['distribution_profile' => '{"hotel_collect_enabled":false}']);
        $this->receive($this->payload(['payment_collect' => 'property']))->assertOk();
        DB::table('properties')->where('id', 20)->update(['distribution_profile' => null]);
        foreach ([['payment_collect' => 'ota'], []] as $change) {
            $this->booking = (string) Str::uuid();
            $this->receive($this->payload($change))->assertOk();
        }
        $this->assertSame(0, OtaPaymentRequest::count());
        $this->booking = (string) Str::uuid();
        $this->receive($this->payload(['payment_collect' => 'property', 'ota_name' => 'Booking.com']))->assertOk();
        $this->assertSame(1, OtaPaymentRequest::count());
        $this->assertNotNull(app(HotelCollectPayments::class)->forAdmin(UserReservation::where('external_id', $this->booking)->firstOrFail()));
        Http::assertNothingSent();
    }

    public function test_unknown_collection_requires_staff_confirmation_and_cannot_override_ota_collect(): void
    {
        Http::fake();
        $this->receive($this->payload(['ota_name' => 'Booking.com']))->assertOk();
        $this->expediaStaff();
        $stay = UserReservation::firstOrFail();
        $path = route('admin.reservations.save-hotel-collect', $stay->id);
        $form = ['reference' => $stay->invoice, 'revision' => $stay->channex_last_revision_id, 'confirmed' => 1];
        $this->postJson($path, array_replace($form, ['confirmed' => 0]))->assertStatus(422);
        $this->post($path, array_replace($form, ['reference' => 'EXP-456']))->assertStatus(409);
        $this->assertSame(0, OtaPaymentRequest::count());
        $this->post($path, $form)->assertRedirect();
        $payment = OtaPaymentRequest::firstOrFail();
        $this->assertSame(8, data_get($stay->fresh()->pricing_snapshot, 'hotel_collect_confirmation.staff_id'));
        $this->get(app(HotelCollectPayments::class)->link($payment))->assertOk()->assertSee('USD 200.00');
        $this->post($path, $form)->assertStatus(409);
        $this->receive($this->payload(['payment_collect' => 'ota', 'status' => 'modified', 'revision_at' => '2026-10-23T16:00:00Z']))->assertOk();
        $this->assertSame('void', $payment->fresh()->status);
        $this->post($path, array_replace($form, ['revision' => $stay->fresh()->channex_last_revision_id]))->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_hotel_collect_checkout_uses_saved_amount_and_verifies_once(): void
    {
        $payment = $this->hotelCollect();
        $stay = UserReservation::firstOrFail();
        $link = app(HotelCollectPayments::class)->link($payment);
        $html = app('view.engine.resolver')->resolve('blade')->get(
            resource_path('views/admin/reservations/hotel-collect.blade.php'), ['booking' => $stay]
        );
        $this->assertStringContainsString('Collect payment', $html);
        $this->get($link)->assertOk()->assertSee('USD 200.45');
        $this->get(route('ota-payments.show', $payment->reference))->assertForbidden();
        $url = 'https://checkout.paystack.com/example';
        $data = ['reference' => $payment->reference, 'status' => 'success', 'currency' => 'USD', 'amount' => 20045];
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => $data + ['authorization_url' => $url]]),
            'api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $data]),
        ]);
        $action = URL::temporarySignedRoute('ota-payments.initialize', $payment->expires_at, ['reference' => $payment->reference]);
        $this->post($action, ['amount' => 1, 'currency' => 'NGN'])->assertRedirect($url);
        $this->post($action)->assertRedirect($url);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['amount'] === 20045 && $request['currency'] === 'USD');
        $callback = Http::recorded()->first()[0]['callback_url'];
        $this->get($callback.'&reference='.$payment->reference)->assertOk()->assertSee('Payment received');
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame($payment->reference, data_get($stay->fresh()->pricing_snapshot, 'hotel_collect.reference'));
        $this->assertFalse((bool) $stay->fresh()->checked);
        $this->assertSame(1, Reservation::count());
        $this->post($action)->assertStatus(410);
        Http::assertSentCount(2);
    }

    public function test_webhook_requires_signature_and_matching_verification_and_ignores_replays(): void
    {
        $payment = $this->hotelCollect();
        $data = ['reference' => $payment->reference, 'status' => 'success', 'currency' => 'USD', 'amount' => 20045,
            'metadata' => ['ota_hotel_collect' => true]];
        $body = json_encode(['event' => 'charge.success', 'data' => $data]);
        $this->postJson('/webhook/payment', json_decode($body, true))->assertStatus(401);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_local')];
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::sequence()
            ->push(['status' => true, 'data' => array_replace($data, ['amount' => 1])])
            ->push(['status' => true, 'data' => $data])]);
        $this->call('POST', '/webhook/payment', [], [], [], $headers, $body)->assertStatus(422);
        $this->assertSame('pending', $payment->fresh()->status);
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/webhook/payment', [], [], [], $headers, $body)->assertOk()->assertJson(['status' => 'paid']);
        }
        Http::assertSentCount(2);
    }

    public function test_changed_collection_voids_the_link_and_expired_unused_link_can_be_renewed(): void
    {
        Http::fake();
        $payment = $this->hotelCollect();
        $payments = app(HotelCollectPayments::class);
        $payment->update(['expires_at' => now()->subMinute()]);
        $link = $payments->renew(UserReservation::firstOrFail());
        $this->get($link)->assertOk();
        $this->receive($this->payload(['payment_collect' => 'ota', 'status' => 'modified', 'revision_at' => '2026-10-23T16:00:00Z']))->assertOk();
        $this->assertSame('void', $payment->fresh()->status);
        $this->get($link)->assertStatus(410);
        Http::assertNothingSent();
    }

    public function test_late_payment_for_cancelled_booking_requires_reconciliation(): void
    {
        $payment = $this->hotelCollect();
        $link = app(HotelCollectPayments::class)->link($payment);
        $this->receive($this->payload(['payment_collect' => 'property', 'status' => 'cancelled',
            'rooms' => [], 'revision_at' => '2026-10-23T16:00:00Z']))->assertOk();
        $this->get($link)->assertStatus(410);
        $data = ['reference' => $payment->reference, 'status' => 'success', 'currency' => 'USD', 'amount' => 20045,
            'metadata' => ['ota_hotel_collect' => true]];
        $body = json_encode(['event' => 'charge.success', 'data' => $data]);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_local')];
        Http::fake(['api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $data])]);
        $this->call('POST', '/webhook/payment', [], [], [], $headers, $body)->assertOk()->assertJson(['status' => 'reconciliation_required']);
        $this->assertNull(data_get(UserReservation::first()->pricing_snapshot, 'hotel_collect'));
        $this->assertSame('cancelled', UserReservation::first()->status);
        $this->assertSame(0, Reservation::count());
    }

    public function test_initialized_payment_cannot_be_renewed_or_replaced(): void
    {
        $payment = $this->hotelCollect();
        $payment->update(['authorization_url' => 'https://checkout.paystack.com/example', 'expires_at' => now()->subMinute()]);
        $this->withoutMiddleware(Admin::class);
        $this->post(route('admin.reservations.collect-payment', $payment->user_reservation_id))->assertStatus(409);
        $this->assertSame(1, OtaPaymentRequest::count());
        $this->assertTrue($payment->fresh()->expires_at->isPast());
    }

    public function test_confirmed_booking_blocks_nights_not_checkout_and_does_not_fake_a_payment(): void
    {
        $data = $this->payload();
        $this->receive($data)->assertOk()->assertJson(['received' => true, 'revision_id' => $data['revision_id'], 'stale' => false])
            ->assertJsonPath('affected.0.to', '2026-11-02');
        $this->assertSame(1, UserReservation::count()); $this->assertSame(1, Reservation::count());
        $this->assertEquals(0, UserReservation::first()->checked);
        $this->assertSame('USD', UserReservation::first()->currency_code);
        $this->assertEquals(200, UserReservation::first()->total);
        $this->assertEquals(100, Reservation::first()->price);
        $this->assertSame(0, $this->availability('2026-11-01'));
        $this->assertSame(0, $this->availability('2026-11-02'));
        $this->assertSame(1, $this->availability('2026-11-03'));
        Bus::assertNotDispatched(NotifyChannexProReservationEvent::class); Mail::assertNothingSent();
    }

    public function test_manual_block_closes_ota_inventory_across_an_existing_booking_and_can_be_removed(): void
    {
        $this->withoutMiddleware(Admin::class);
        DB::table('apartments')->where('id', 58)->update(['name' => 'Senna', 'quantity' => 2]);
        $this->receive($this->payload([
            'check_in' => '2026-12-22', 'check_out' => '2027-01-03',
            'rooms' => [['room_type_id' => '58', 'rate_plan_id' => 'standard:58', 'quantity' => 1,
                'amount' => 200, 'check_in' => '2026-12-22', 'check_out' => '2027-01-03']],
        ]))->assertOk();

        $dates = ['apartment_id' => 58, 'checkin' => '2026-12-19', 'checkout' => '2028-01-01'];
        $this->post(route('admin.blocks.store'), $dates)->assertRedirect(route('admin.blocks.index'));
        $block = Reservation::where('is_blocked', true)->sole();
        $this->postJson(route('admin.blocks.store'), $dates)->assertStatus(422)->assertJsonValidationErrors('checkin');
        $this->assertSame(2, Reservation::count());

        $export = app(AriExportService::class)->export(Property::findOrFail(20), Carbon::parse('2026-12-18'), Carbon::parse('2028-01-01'));
        $this->assertSame([
            ['room_type_id' => '58', 'date_from' => '2026-12-18', 'date_to' => '2026-12-18', 'availability' => 2, 'stop_sell' => false],
            ['room_type_id' => '58', 'date_from' => '2026-12-19', 'date_to' => '2027-12-31', 'availability' => 0, 'stop_sell' => true],
            ['room_type_id' => '58', 'date_from' => '2028-01-01', 'date_to' => '2028-01-01', 'availability' => 2, 'stop_sell' => false],
        ], $export['availability']);
        $this->assertSame([false, true, false], array_column($export['restrictions'], 'stop_sell'));
        Bus::assertDispatched(NotifyChannexProReservationEvent::class, fn ($job) => $job->payload['event'] === 'reservation.created'
            && $job->payload['reservation']['is_blocked'] === true
            && $job->payload['affected'][0]['from'] === '2026-12-19'
            && $job->payload['affected'][0]['to'] === '2027-12-31');

        $this->delete(route('admin.blocks.destroy', ['block' => $block->id]), ['selected' => [$block->id]])
            ->assertRedirect(route('admin.blocks.index'));
        $this->assertSame(1, Reservation::count());
        $this->assertSame(1, $this->availability('2026-12-22'));
        $this->assertSame(2, $this->availability('2027-01-03'));
        Bus::assertDispatched(NotifyChannexProReservationEvent::class, fn ($job) => $job->payload['event'] === 'reservation.deleted'
            && $job->payload['reservation']['is_blocked'] === true
            && $job->payload['affected'][0]['to'] === '2027-12-31');
        Mail::assertNothingSent();
    }

    public function test_duplicate_revision_returns_same_receipt_and_never_creates_a_second_stay(): void
    {
        $data = $this->payload(); $first = $this->receive($data)->assertOk()->json();
        $this->assertSame($first, $this->receive($data)->assertOk()->json());
        $this->assertSame(1, UserReservation::count()); $this->assertSame(1, Reservation::count());
        $this->assertSame(1, DB::table('channexpro_booking_receipts')->count());
    }

    public function test_revision_id_cannot_be_reused_to_mutate_an_existing_booking(): void
    {
        $data = $this->payload(); $this->receive($data)->assertOk();
        $data['amount'] = 999; $this->receive($data)->assertStatus(409);
        $this->assertEquals(200, UserReservation::first()->total);
    }

    public function test_date_modification_replaces_only_this_booking_and_preserves_both_ari_windows_for_retries(): void
    {
        $this->receive($this->payload())->assertOk();
        $data = $this->payload(['status' => 'modified', 'revision_at' => '2026-10-23T16:00:00Z',
            'check_in' => '2026-11-05', 'check_out' => '2026-11-07',
            'rooms' => [['room_type_id' => '58', 'rate_plan_id' => 'standard:58', 'quantity' => 1,
                'amount' => 200, 'check_in' => '2026-11-05', 'check_out' => '2026-11-07']]]);
        $result = $this->receive($data)->assertOk()->json();
        $this->assertCount(2, $result['affected']);
        $this->assertSame('2026-11-01', $result['affected'][0]['from']);
        $this->assertSame('2026-11-05', $result['affected'][1]['from']);
        $this->assertSame($result, $this->receive($data)->assertOk()->json());
        $this->assertSame(1, UserReservation::count()); $this->assertSame(1, Reservation::count());
        $this->assertSame(1, $this->availability('2026-11-01')); $this->assertSame(0, $this->availability('2026-11-05'));
    }

    public function test_cancellation_releases_only_its_own_room_lines_not_another_confirmed_booking(): void
    {
        $this->receive($this->payload())->assertOk();
        $second = $this->payload(['booking_id' => (string) Str::uuid()]); $this->receive($second)->assertOk();
        $cancel = $this->payload(['status' => 'cancelled', 'rooms' => [], 'revision_at' => '2026-10-23T16:00:00Z']);
        $result = $this->receive($cancel)->assertOk()->json();
        $this->assertSame('2026-11-02', $result['affected'][0]['to']);
        $this->assertSame(2, UserReservation::count()); $this->assertSame(1, Reservation::count());
        $this->assertEquals(1, UserReservation::where('external_id', $this->booking)->first()->is_cancelled);
        $this->assertSame(0, $this->availability('2026-11-01'));
        $second['revision_id'] = (string) Str::uuid(); $second['revision_at'] = '2026-10-23T16:00:00Z';
        $second['status'] = 'cancelled'; $second['rooms'] = [];
        $this->receive($second)->assertOk();
        $this->assertSame(1, $this->availability('2026-11-01'));
    }

    public function test_late_old_revision_cannot_resurrect_a_cancelled_booking_even_with_microsecond_timestamps(): void
    {
        $this->receive($this->payload(['status' => 'cancelled', 'revision_at' => '2026-10-23T15:00:00.923456Z', 'rooms' => []]))->assertOk();
        $this->receive($this->payload())->assertOk()->assertJson(['stale' => true, 'affected' => []]);
        $this->assertSame(0, Reservation::count()); $this->assertSame('cancelled', UserReservation::first()->status);
    }

    public function test_cross_property_room_is_rejected_before_creating_any_record(): void
    {
        $data = $this->payload(); $data['rooms'][0]['room_type_id'] = '59';
        $this->receive($data)->assertStatus(422);
        $this->assertSame(0, Reservation::count()); $this->assertSame(0, UserReservation::count());
        $this->assertSame(0, DB::table('channexpro_booking_receipts')->count());
    }

    public function test_missing_and_wrong_tokens_are_rejected_without_writing(): void
    {
        $this->postJson('/api/channexpro/reservations', $this->payload())->assertStatus(401);
        $this->postJson('/api/channexpro/reservations', $this->payload(), ['Authorization' => 'Bearer wrong'])->assertStatus(401);
        $this->assertSame(0, UserReservation::count());
    }

    public function test_missing_server_token_or_disabled_receiver_fail_closed(): void
    {
        config(['services.channexpro.shared_token' => '']); $this->receive($this->payload())->assertStatus(503);
        config(['services.channexpro.shared_token' => 'cp-test', 'services.channexpro.reservations_enabled' => false]);
        $this->receive($this->payload())->assertStatus(503); $this->assertSame(0, UserReservation::count());
    }

    public function test_invalid_dates_are_rejected_and_cancellation_of_absent_booking_is_idempotent(): void
    {
        $data = $this->payload(); $data['rooms'][0]['check_out'] = $data['rooms'][0]['check_in'];
        $this->receive($data)->assertStatus(422);
        $cancel = $this->payload(['status' => 'cancelled', 'rooms' => []]);
        $this->receive($cancel)->assertOk(); $this->receive($cancel)->assertOk();
        $this->assertSame(0, Reservation::count()); $this->assertSame(1, UserReservation::count());
    }

    public function test_existing_legacy_ota_booking_is_updated_in_place_not_duplicated(): void
    {
        $header = UserReservation::create(['property_id' => 20, 'external_id' => $this->booking, 'status' => 'confirmed']);
        $this->receive($this->payload())->assertOk();
        $this->assertSame(1, UserReservation::count()); $this->assertSame($header->id, Reservation::first()->user_reservation_id);
    }
}
