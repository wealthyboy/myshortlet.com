<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Bills\BillController;
use App\Models\ApartmentBill;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApartmentBillTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'bills_test', 'database.connections.bills_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ], 'cache.default' => 'array']);
        DB::purge('bills_test');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('system_settings', function (Blueprint $table) { $table->id(); });
        Schema::create('apartments', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('owner_email')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
        require_once database_path('migrations/2027_01_02_000001_create_apartment_bills_table.php');
        (new \CreateApartmentBillsTable)->up();
        DB::table('apartments')->insert(['id' => 1, 'name' => 'Eiffel', 'owner_email' => 'owner@example.com']);
        $this->app->instance(\App\Http\ViewComposer\NavComposer::class, new class {
            public function compose($view) {}
        });
    }

    private function data(array $overrides = [])
    {
        $data = array_replace([
            'recipient_name' => 'Example Owner', 'recipient_email' => '', 'apartment_id' => 1,
            'charge_type' => 'estimated_billing', 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31',
            'currency' => 'NGN', 'items' => [['description' => 'Electricity', 'amount' => '10.10'], ['description' => 'Water', 'amount' => '0.20']],
        ], $overrides);
        if ($data['charge_type'] === 'service_charge') {
            foreach ($data['items'] as &$item) {
                $item += ['starts_on' => '2027-01-01', 'ends_on' => '2027-01-31'];
            }
            unset($item);
        }
        return $data;
    }

    private function createBill(array $overrides = [])
    {
        (new BillController)->store(Request::create('/admin/bills', 'POST', $this->data($overrides)));
        return ApartmentBill::latest('id')->firstOrFail();
    }

    public function test_save_uses_exact_minor_units_and_never_sends_email()
    {
        Mail::shouldReceive('send')->never();
        $bill = $this->createBill();
        $this->assertSame(1030, $bill->total_minor);
        $this->assertSame(1010, $bill->items[0]['amount_minor']);
        $this->assertSame('not_sent', $bill->email_status);
        $this->assertSame('owner@example.com', $bill->deliveryEmail());
        $this->assertSame('Eiffel', $bill->apartment_name);
        $this->assertNull($bill->sent_at);
    }

    public function test_validation_rejects_bad_period_amount_and_apartment()
    {
        foreach ([['ends_on' => '2026-12-01'], ['apartment_id' => 999], ['items' => [['description' => 'Bad', 'amount' => '1.001']]], ['charge_type' => 'other']] as $bad) {
            try {
                $this->createBill($bad);
                $this->fail('Expected validation failure');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
        $this->assertSame(0, ApartmentBill::count());
    }

    public function test_override_email_receives_pdf_and_sent_bill_cannot_change()
    {
        $bill = $this->createBill(['recipient_email' => 'override@example.com', 'charge_type' => 'service_charge']);
        Mail::shouldReceive('send')->once()->withArgs(function ($view, $data, $callback) {
            $message = \Mockery::mock(\Illuminate\Mail\Message::class);
            $message->shouldReceive('to')->once()->with('override@example.com')->andReturnSelf();
            $message->shouldReceive('bcc')->once()->with('info@avenuemontaigne.ng')->andReturnSelf();
            $message->shouldReceive('subject')->once()->with(\Mockery::on(function ($s) { return strpos($s, 'Service Charge') !== false; }))->andReturnSelf();
            $message->shouldReceive('attachData')->once()->with(\Mockery::on(function ($pdf) { return strpos($pdf, '%PDF-') === 0; }), 'AVM-BILL-000001.pdf', ['mime' => 'application/pdf'])->andReturnSelf();
            $callback($message);
            return $view === 'admin.bills.email';
        });
        (new BillController)->send($bill);
        $bill->refresh();
        $this->assertSame('sent', $bill->email_status);
        $this->assertSame('override@example.com', $bill->sent_to);
        $this->assertNotNull($bill->sent_at);
        try {
            (new BillController)->update(Request::create('/', 'PUT', $this->data()), $bill);
            $this->fail('Sent bill must be immutable');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    public function test_pdf_has_title_period_logo_and_escaped_description()
    {
        $bill = $this->createBill(['items' => [['description' => '<script>test</script>', 'amount' => '1']]]);
        $html = view('admin.bills.pdf', compact('bill'))->render();
        $this->assertStringContainsString('Electricity Charge', $html);
        $this->assertStringContainsString('31 Jan 2027', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('rgb(248,245,244)', $html);
        $this->assertStringContainsString('#342c27', $html);
        $this->assertStringContainsString('37 Cooper Road, Ikoyi, Lagos', $html);
        $this->assertStringContainsString('Payment Details', $html);
        $this->assertStringContainsString('1309013582', $html);
        $this->assertStringNotContainsString('Night(s)', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $response = (new BillController)->pdf($bill);
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_missing_email_does_not_send()
    {
        DB::table('apartments')->update(['owner_email' => null]);
        $bill = $this->createBill();
        Mail::shouldReceive('send')->never();
        (new BillController)->send($bill);
        $this->assertSame('not_sent', $bill->fresh()->email_status);
    }

    public function test_mail_failure_records_failure_without_marking_sent()
    {
        $bill = $this->createBill();
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('Transport failed'));
        (new BillController)->send($bill);
        $this->assertSame('failed', $bill->fresh()->email_status);
        $this->assertNull($bill->fresh()->sent_at);
    }

    public function test_owner_email_fallback_sends_and_failed_bill_can_be_retried()
    {
        $bill = $this->createBill();
        $bill->update(['email_status' => 'failed']);
        Mail::shouldReceive('send')->once()->withArgs(function ($view, $data, $callback) {
            $message = \Mockery::mock(\Illuminate\Mail\Message::class);
            $message->shouldReceive('to')->once()->with('owner@example.com')->andReturnSelf();
            $message->shouldReceive('bcc')->once()->with('info@avenuemontaigne.ng')->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $message->shouldReceive('attachData')->once()->andReturnSelf();
            $callback($message);
            return true;
        });
        (new BillController)->send($bill);
        $this->assertSame('sent', $bill->fresh()->email_status);
        $this->assertSame('owner@example.com', $bill->fresh()->sent_to);
    }

    public function test_processing_lock_blocks_competing_sends_and_edits()
    {
        $bill = $this->createBill();
        $lock = \Illuminate\Support\Facades\Cache::lock('apartment-bill:'.$bill->id, 120);
        $this->assertTrue($lock->get());
        Mail::shouldReceive('send')->never();
        try {
            (new BillController)->send($bill);
            (new BillController)->update(Request::create('/', 'PUT', $this->data(['recipient_name' => 'Changed'])), $bill);
            $this->assertSame('not_sent', $bill->fresh()->email_status);
            $this->assertSame('Example Owner', $bill->fresh()->recipient_name);
        } finally {
            $lock->release();
        }
    }

    public function test_filters_include_overlapping_periods_and_exclude_other_types()
    {
        $this->createBill();
        $this->createBill(['charge_type' => 'service_charge']);
        $view = (new BillController)->index(Request::create('/', 'GET', ['charge_type' => 'estimated_billing', 'from' => '2027-01-15', 'to' => '2027-02-01']));
        $this->assertSame(1, $view->getData()['bills']->total());
        $view = (new BillController)->index(Request::create('/', 'GET', ['to' => '2026-12-31']));
        $this->assertSame(0, $view->getData()['bills']->total());
    }

    public function test_admin_form_and_list_render_and_keep_user_text_escaped()
    {
        $user = new \App\Models\User;
        $user->forceFill(['id' => 1, 'name' => 'Admin', 'email' => 'admin@example.com']);
        $this->app->instance(\App\Http\Helper::class, new class { public function active_link(array $urls) { return ''; } });
        $this->actingAs($user);
        \Illuminate\Support\Facades\View::share('errors', new \Illuminate\Support\ViewErrorBag);
        $bill = $this->createBill(['recipient_name' => '<script>Owner</script>']);
        $controller = new BillController;
        $html = $controller->create()->render();
        $this->assertStringContainsString('Save bill', $html);
        $this->assertStringContainsString('Billing period start', $html);
        $html = $controller->edit($bill)->render();
        $this->assertStringContainsString('&lt;script&gt;Owner&lt;/script&gt;', $html);
        $html = $controller->index(Request::create('/', 'GET'))->render();
        $this->assertStringContainsString('AVM-BILL-000001', $html);
        $this->assertStringContainsString('Download PDF', $html);
    }

    public function test_service_charge_items_have_independent_periods_and_summary_uses_their_range()
    {
        $bill = $this->createBill(['charge_type' => 'service_charge', 'items' => [
            ['description' => 'Water', 'amount' => '10', 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-28'],
            ['description' => 'Security', 'amount' => '20', 'starts_on' => '2027-01-15', 'ends_on' => '2027-03-15'],
        ]]);
        $this->assertSame('2027-01-15', $bill->starts_on->format('Y-m-d'));
        $this->assertSame('2027-03-15', $bill->ends_on->format('Y-m-d'));
        $this->assertSame('2027-02-01', $bill->items[0]['starts_on']);
        $this->assertSame(3000, $bill->total_minor);
        $html = view('admin.bills.pdf', compact('bill'))->render();
        $this->assertStringContainsString('28 Feb 2027', $html);
        $this->assertStringContainsString('15 Mar 2027', $html);
    }

    public function test_each_service_item_requires_a_valid_ordered_period()
    {
        foreach ([['starts_on' => '', 'ends_on' => '2027-01-31'], ['starts_on' => '2027-02-10', 'ends_on' => '2027-02-01']] as $period) {
            try {
                $this->createBill(['charge_type' => 'service_charge', 'items' => [array_merge(['description' => 'Water', 'amount' => '10'], $period)]]);
                $this->fail('Item period must be valid');
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $this->assertNotEmpty($exception->errors());
            }
        }
    }

    public function test_bills_feed_report_ledgers_once_and_updates_replace_the_amount()
    {
        Schema::create('power_estimated_utility_bills', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('apartment_bill_id')->nullable()->unique();
            $t->string('unit'); $t->date('bill_date'); $t->decimal('amount',18,2); $t->text('description'); $t->timestamps();
        });
        Schema::create('service_charge_transactions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('apartment_bill_id')->nullable()->unique();
            foreach (['transid','acctid','apartment_key','description','raw_record'] as $name) $t->text($name);
            foreach (['debit','credit','balance'] as $name) $t->decimal($name,18,2);
            $t->dateTime('tstamp'); $t->timestamps();
        });
        $bill = $this->createBill();
        \App\Support\ApartmentBillReports::sync($bill);
        $this->assertSame(1, DB::table('power_estimated_utility_bills')->count());
        $this->assertEquals(10.30, DB::table('power_estimated_utility_bills')->sum('amount'));
        $bill->update(['charge_type'=>'service_charge','total_minor'=>2500]);
        \App\Support\ApartmentBillReports::sync($bill);
        \App\Support\ApartmentBillReports::sync($bill);
        $this->assertSame(0, DB::table('power_estimated_utility_bills')->count());
        $this->assertSame(1, DB::table('service_charge_transactions')->count());
        $this->assertEquals(25, DB::table('service_charge_transactions')->sum('debit'));
        $this->assertEquals(0, DB::table('service_charge_transactions')->sum('credit'));
        $bill->update(['currency'=>'USD']);
        $this->assertFalse(\App\Support\ApartmentBillReports::sync($bill));
    }

    public function test_bill_routes_require_admin_access()
    {
        $this->withoutExceptionHandling();
        foreach (['GET', 'POST'] as $method) {
            try {
                $this->call($method, '/admin/bills', $method === 'POST' ? $this->data() : []);
                $this->fail('Anonymous access must be denied');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame(404, $exception->getStatusCode());
            }
        }
    }
}
