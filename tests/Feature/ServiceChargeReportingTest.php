<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PowerStats\PowerImporter;
use App\Services\PowerStats\ServiceChargeImporter;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ServiceChargeReportingTest extends TestCase
{
    private $originalRequestUri;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalRequestUri = $_SERVER['REQUEST_URI'] ?? null;
        config(['database.default' => 'service_charge_test', 'database.connections.service_charge_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ], 'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge('service_charge_test');
        require_once database_path('migrations/2026_12_02_210000_create_service_charge_tables.php');
        require_once database_path('migrations/2026_12_02_200000_create_power_saved_reports_table.php');
        (new \CreateServiceChargeTables)->up();
        (require database_path('migrations/2026_12_05_080000_add_balance_to_service_charge_saved_reports.php'))->up();
        (new \CreatePowerSavedReportsTable)->up();
        (require database_path('migrations/2026_12_15_000003_add_estimated_billing_total_to_power_saved_reports.php'))->up();
        (require database_path('migrations/2026_12_15_000004_add_approval_to_power_saved_reports.php'))->up();
        (require database_path('migrations/2026_12_17_000001_add_vending_tariff_range_to_power_saved_reports.php'))->up();
        (require database_path('migrations/2026_12_02_230000_create_apartment_miscellaneous_expenses_table.php'))->up();
        $this->app->instance(\App\Http\ViewComposer\NavComposer::class, new class {
            public function compose($view) {}
        });
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        if ($this->originalRequestUri === null) {
            unset($_SERVER['REQUEST_URI']);
        } else {
            $_SERVER['REQUEST_URI'] = $this->originalRequestUri;
        }
        parent::tearDown();
    }

    public function test_jqgrid_import_fetches_all_2380_rows_and_repeated_imports_update_without_duplicates(): void
    {
        foreach ([0, 5] as $amendedCredit) {
            $pages = [];
            for ($page = 1; $page <= 5; $page++) {
                $rows = [];
                for ($id = ($page - 1) * 500 + 1; $id <= min($page * 500, 2380); $id++) {
                    $rows[] = $this->row($id, ['credit' => $id === 1 ? $amendedCredit : 0]);
                }
                $pages[] = ['total' => '5', 'page' => (string) $page, 'records' => '2380', 'rows' => $rows];
            }
            $history = [];
            $this->assertSame(2380, $this->importer($pages, $history)->import());
            $actualPages = [];
            foreach ($history as $request) {
                parse_str($request['request']->getUri()->getQuery(), $query);
                $this->assertSame('acctid asc, transid', $query['sidx']);
                $actualPages[] = (int) $query['jqgrid_page'];
            }
            $this->assertSame([1, 2, 3, 4, 5], $actualPages);
            $this->assertDatabaseCount('service_charge_transactions', 2380);
        }
        $this->assertSame(5.0, (float) DB::table('service_charge_transactions')->where('transid', '1')->value('credit'));
    }

    public function test_incomplete_import_is_all_or_nothing_and_errors_are_safe(): void
    {
        $history = [];
        $importer = $this->importer([['total' => 2, 'records' => 2, 'page' => 1, 'rows' => [$this->row(1)]], new Response(500, [], 'private cookie fixture')], $history);
        try {
            $importer->import();
            $this->fail('Expected an incomplete import to fail.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('page 2', $error->getMessage());
            $this->assertStringNotContainsString('private cookie', $error->getMessage());
        }
        $this->assertDatabaseCount('service_charge_transactions', 0);
        $this->assertDatabaseHas('service_charge_sync_runs', ['status' => 'failed']);
    }

    public function test_login_failure_does_not_leak_vendor_credentials(): void
    {
        $portal = Mockery::mock(PowerImporter::class);
        $portal->shouldReceive('authenticatedClient')->once()->andThrow(new RuntimeException('sensitive fixture credential'));
        try {
            (new ServiceChargeImporter($portal))->import();
            $this->fail('Expected sign-in to fail.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Unable to sign in', $error->getMessage());
            $this->assertStringNotContainsString('sensitive fixture', DB::table('service_charge_sync_runs')->value('message'));
        }
    }

    public function test_reports_use_mapped_units_snapshot_totals_and_do_not_delete_vendor_data(): void
    {
        $this->getJson(route('admin.service-charge.index'))->assertNotFound();
        $user = new User(['name' => 'Reporting admin', 'email' => 'reporting@example.test']);
        $user->id = 1;
        $user->setRelation('users_permission', new \App\Models\UserPermission);
        $this->actingAs($user);
        $history = [];
        $this->importer([['total' => 1, 'records' => 4, 'rows' => [
            $this->row(1, ['debit' => '1,000.00']),
            $this->row(2, ['description' => 'Monthly Power Fixed Charge', 'debit' => '250.00']),
            $this->row(3, ['description' => 'Flutterwave payment', 'credit' => '1,000.50']),
            $this->row(4, ['acctid' => 'C2FLOOOR1', 'description' => 'Quarterly Service Charge', 'debit' => '500.00']),
        ]]], $history)->import();
        $range = ['start_date' => '2026-03-01', 'end_date' => '2026-03-31'];
        $_SERVER['REQUEST_URI'] = '/admin/service-charge/create';
        $this->get(route('admin.service-charge.create', $range))->assertOk()->assertSee('Monthly Power Fixed Charge')->assertSee('Mars')->assertSee('Le-Maison')
            ->assertSee('Open Miscellaneous Expenses')->assertDontSee('data-apartment-expense-form', false);
        $this->get(route('admin.service-charge.create', $range + ['scope' => 'apartment', 'unit' => 'AFLOOR1']))
            ->assertOk()->assertSee('data-apartment-expense-form', false)->assertSee('Save Expenses')->assertDontSee('Open Miscellaneous Expenses');
        $this->post(route('admin.service-charge.reports.store'), $range + ['scope' => 'apartment', 'unit' => 'AFLOOR1'])->assertRedirect(route('admin.service-charge.index'));
        $this->post(route('admin.service-charge.reports.store'), $range + ['scope' => 'all_apartments'])->assertRedirect(route('admin.service-charge.index'));
        $reports = DB::table('service_charge_saved_reports')->orderBy('id')->get();
        $this->assertSame(1250.0, (float) $reports[0]->total_billed);
        $this->assertSame(1000.5, (float) $reports[0]->payments_received);
        $this->assertSame(-249.5, (float) $reports[0]->net_movement);
        $this->assertSame(1750.0, (float) $reports[1]->total_billed);
        foreach ($reports as $report) {
            $this->get(route('admin.service-charge.reports.download', $report->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $pdf = Storage::disk('local')->get($report->file_path);
            $this->assertStringStartsWith('%PDF', $pdf);
            if ($directory = getenv('AVM_TEST_PDF_DIR')) file_put_contents($directory.'/'.$report->scope.'.pdf', $pdf);
        }
        $this->delete(route('admin.service-charge.reports.delete', $reports[0]->id))->assertRedirect();
        $this->assertDatabaseCount('service_charge_transactions', 4);
        $this->assertDatabaseCount('service_charge_saved_reports', 1);
    }

    public function test_electricity_index_includes_bill_snapshot_in_expenses_and_shows_signed_balance(): void
    {
        $this->prepareElectricityReport();
        DB::table('power_saved_reports')->insert(['title' => 'Snapshot', 'scope' => 'owner',
            'start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'electricity_vended' => 400,
            'diesel_total' => 200, 'misc_total' => 100, 'bill_total' => 150, 'file_path' => 'fixture.pdf',
            'created_at' => '2026-12-13 10:26:16']);
        $_SERVER['REQUEST_URI'] = '/admin/utility-stats';
        $this->get(route('admin.utility-stats.index'))->assertOk()->assertSee('Expenses')->assertSee('Balance')
            ->assertSee('450.00')->assertSee('-50.00')->assertSee('ur-money utility-loss', false)
            ->assertSee('1st - 31st March 2026')->assertSee('13th December 2026, 10:26:16 AM');
        Storage::disk('local')->put('fixture.pdf', '%PDF-existing-contents');
        $existing = DB::table('power_saved_reports')->first();
        $this->get(route('admin.utility-stats.reports.download', $existing->id))->assertOk();
        $this->assertSame('%PDF-existing-contents', Storage::disk('local')->get('fixture.pdf'));

        $pdfData = [
            'start' => '2026-03-01', 'end' => '2026-03-31', 'scope' => 'owner', 'unit' => null,
            'rows' => collect([(object) ['amount' => 400, 'cost' => 375, 'kwh' => '80.6000', 'external_label' => 'AFLOOR1', 'account' => 'AFLOOR1',
                'meter_number' => '001', 'token_date' => '2026-03-06', 'tariff' => '585.0000', 'payment_ref' => 'Sample', 'token' => '1234']]),
            'dieselRows' => collect([(object) [
                'purchase_date' => '2026-03-06', 'litres' => 34, 'total_cost' => 560, 'supplier' => 'Sample supplier',
                'notes' => 'Sample diesel delivery', 'receipt_name' => 'private-receipt-fixture.jpeg',
            ]]),
            'miscRows' => collect(), 'billRows' => collect(), 'estimatedBillRows' => collect(),
        ];
        $html = view('admin.power-stats.pdf', $pdfData)->render();
        $this->assertStringContainsString('<h2>Diesel purchases</h2>', $html);
        $this->assertStringContainsString('Sample diesel delivery', $html);
        $this->assertStringContainsString('<td>585</td><td>80.6</td>', $html);
        $this->assertStringContainsString('Total purchased: 80.6 kWh', $html);
        $this->assertStringNotContainsString('585.0000', $html);
        $this->assertStringNotContainsString('80.6000', $html);
        $this->assertStringContainsString('6th March 2026', $html);
        $this->assertStringContainsString('<th>Diesel supply</th><td>₦560.00</td>', $html);
        $this->assertStringContainsString('class="utility-loss">−₦160.00', $html);
        $this->assertStringContainsString('Total power expenditure (electricity bill + diesel + miscellaneous): ₦560.00', $html);
        $pdf = app('dompdf.wrapper')->loadView('admin.power-stats.pdf', $pdfData)->setPaper('a4', 'landscape')->output();
        $this->assertStringStartsWith('%PDF', $pdf);
        if ($directory = getenv('AVM_TEST_PDF_DIR')) file_put_contents($directory.'/electricity.pdf', $pdf);
    }

    public function test_generated_reports_show_eko_power_diesel_and_refresh_estimated_revenue_on_regeneration(): void
    {
        $this->prepareElectricityReport();
        $range = ['scope' => 'owner', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30'];
        DB::table('power_transactions')->insert(['source_key' => 'nov-meter', 'token_date' => '2026-11-12 08:00:00', 'amount' => 400]);
        DB::table('power_estimated_utility_bills')->insert(['bill_date' => '2026-11-12', 'amount' => 40, 'unit' => 'AFLOOR1']);
        DB::table('power_utility_bills')->insert(['bill_date' => '2026-11-12', 'amount' => 150]);
        DB::table('power_diesel_purchases')->insert(['purchase_date' => '2026-11-12', 'total_cost' => 200]);
        DB::table('power_miscellaneous_expenses')->insert(['expense_date' => '2026-11-12', 'amount' => 100, 'description' => 'Maintenance']);

        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect();
        $report = DB::table('power_saved_reports')->first();
        $this->assertEquals(40, $report->estimated_billing_total);
        DB::table('power_saved_reports')->where('id', $report->id)->update(['estimated_billing_total' => null]);
        DB::table('power_estimated_utility_bills')->insert(['bill_date' => '2026-11-13', 'amount' => 120, 'unit' => 'AFLOOR3']);
        $list = route('admin.utility-stats.index', ['month' => '2026-11', 'scope' => 'owner']);
        $this->get($list)->assertOk()
            ->assertSeeInOrder(['Electricity revenue', 'Eko Power', 'Diesel (₦)', 'Expenses (₦)', 'Balance (₦)', 'Last generated'])
            ->assertSeeInOrder(['₦440.00', 'Includes ₦40.00 estimated', '₦150.00', '₦200.00', '₦450.00', '₦-10.00'])
            ->assertSee('ur-money utility-loss', false)->assertSee('Regenerate');

        $this->from($list)->post(route('admin.utility-stats.reports.update', $report->id), [
            '_method' => 'PATCH', 'version' => hash('sha256', $report->file_path), 'from_report_list' => 1,
        ])->assertRedirect($list);
        $updated = DB::table('power_saved_reports')->find($report->id);
        $this->assertDatabaseCount('power_saved_reports', 1);
        $this->assertEquals(400, $updated->electricity_vended);
        $this->assertEquals(160, $updated->estimated_billing_total);
        $this->assertNotSame($report->file_path, $updated->file_path);
        $this->get($list)->assertOk()
            ->assertSeeInOrder(['₦560.00', 'Includes ₦160.00 estimated', '₦150.00', '₦200.00', '₦450.00', '₦110.00'])
            ->assertSee('ur-money utility-profit', false)->assertDontSee('₦-10.00');
        $this->get(route('admin.utility-stats.reports.download', $report->id))->assertOk();
    }

    public function test_approved_monthly_reports_cannot_be_changed_or_deleted_and_keep_their_download(): void
    {
        $this->prepareElectricityReport();
        $range = ['scope' => 'owner', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30'];
        DB::table('power_transactions')->insert(['source_key' => 'nov-vending', 'token_date' => '2026-11-12 08:00:00', 'amount' => 400]);
        DB::table('power_estimated_utility_bills')->insert(['bill_date' => '2026-11-12', 'amount' => 40, 'unit' => 'AFLOOR1']);
        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect();
        $report = DB::table('power_saved_reports')->first();
        DB::table('power_saved_reports')->where('id', $report->id)->update(['estimated_billing_total' => null]);
        $version = hash('sha256', $report->file_path);
        $originalPdf = Storage::disk('local')->get($report->file_path);
        $approve = route('admin.utility-stats.reports.approve', $report->id);
        $edit = route('admin.utility-stats.reports.edit', $report->id);
        $list = route('admin.utility-stats.index', ['scope' => 'owner']);
        $this->get($list)->assertOk()->assertSee($approve, false)->assertSee($edit, false);
        $this->postJson($approve, ['version' => str_repeat('0', 64)])
            ->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->from($list)->post($approve, ['version' => $version])->assertRedirect($list)
            ->assertSessionHas('success', 'Report approved and locked.');
        $approved = DB::table('power_saved_reports')->find($report->id);
        $this->assertNotNull($approved->approved_at);
        $this->assertEquals(1, $approved->approved_by);
        $this->assertEquals(40, $approved->estimated_billing_total);
        $this->assertSame($report->updated_at, $approved->updated_at);
        $this->post($approve, ['version' => $version])->assertRedirect();
        $this->assertSame($approved->approved_at, DB::table('power_saved_reports')->find($report->id)->approved_at);

        DB::table('power_estimated_utility_bills')->update(['amount' => 999]);
        $this->get($list)->assertOk()->assertSee('Approved')->assertSee('disabled>Edit</button>', false)
            ->assertDontSee($edit, false)->assertDontSee('Regenerate</button>', false)
            ->assertSee('₦440.00')->assertDontSee('₦1,399.00');
        $this->get($edit)->assertStatus(409);
        $this->patchJson(route('admin.utility-stats.reports.update', $report->id), ['version' => $version])->assertStatus(409);
        $this->deleteJson(route('admin.utility-stats.reports.delete', $report->id))->assertStatus(409);
        $this->postJson(route('admin.utility-stats.reports.store'), $range)->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->get(route('admin.utility-stats.reports.download', $report->id))->assertOk();
        $this->assertDatabaseCount('power_saved_reports', 1);
        $this->assertSame($originalPdf, Storage::disk('local')->get($report->file_path));
    }

    public function test_electricity_dashboard_details_follow_the_selected_month_and_count_distinct_apartments(): void
    {
        $this->prepareElectricityReport();
        $purchase = [
            'external_label' => 'C2FLOOR1',
            'account' => 'C2FLOOR1',
            'meter_number' => 'M-1',
            'token_date' => '2025-12-15 12:00:00',
            'amount' => 1200,
            'kwh' => 10,
            'payment_ref' => 'DECEMBER-PURCHASE',
        ];
        DB::table('power_transactions')->insert([
            array_replace($purchase, ['source_key' => 'december-le-maison']),
            array_replace($purchase, ['source_key' => 'december-le-maison-alias', 'meter_number' => 'M-2', 'account' => ' c2flooor1 ', 'external_label' => ' c2flooor1 ']),
            array_replace($purchase, ['source_key' => 'december-black-onyx', 'account' => null, 'external_label' => 'C2FLOOR3']),
            array_replace($purchase, ['source_key' => 'december-boutique', 'account' => 'BOUTIQUE', 'external_label' => 'BOUTIQUE', 'meter_number' => 'BOUTIQUE-METER']),
            array_replace($purchase, ['source_key' => 'october-restaurant', 'account' => null, 'external_label' => ' restaurant ', 'meter_number' => 'RESTAURANT-METER', 'token_date' => '2025-10-08 10:00:00']),
            array_replace($purchase, ['source_key' => 'october-nor-first', 'account' => 'AFLOOR3', 'external_label' => 'AFLOOR3', 'meter_number' => 'NOR-OLDER', 'token_date' => '2025-10-01 09:00:00']),
            array_replace($purchase, ['source_key' => 'october-nor-last', 'account' => 'AFLOOR3', 'external_label' => 'AFLOOR3', 'meter_number' => 'NOR-LATEST', 'token_date' => '2025-10-10 10:00:00']),
            array_replace($purchase, ['source_key' => 'january-nor', 'account' => 'AFLOOR3', 'external_label' => 'AFLOOR3', 'token_date' => '2026-01-01 00:00:00', 'payment_ref' => 'JANUARY-PURCHASE']),
        ]);

        $month = ['month' => '2025-12'];
        $vended = route('admin.utility-stats.details', ['metric' => 'vended'] + $month);
        $transactions = route('admin.utility-stats.details', ['metric' => 'transactions'] + $month);
        $apartments = route('admin.utility-stats.details', ['metric' => 'apartments'] + $month);
        $dashboard = $this->get(route('admin.utility-stats.index', $month))
            ->assertOk()->assertSee('December 2025')->assertSee('₦4,800.00')
            ->assertSee('Total electricity vended')->assertSee('Total transactions')
            ->assertSee('Apartments that vended electricity');
        $this->assertSame(4, (int) $dashboard->viewData('monthly')->transactions);
        $this->assertSame(2, $dashboard->viewData('apartmentCount'));
        $dashboard->assertSee($vended)->assertSee($transactions)->assertSee($apartments);

        $this->get($vended)->assertOk()->assertSee('Total electricity vended')
            ->assertSee('₦4,800.00')->assertSee('M-1')->assertSee('M-2')->assertSee('1st - 31st December 2025')
            ->assertDontSee('DECEMBER-PURCHASE')->assertDontSee('Apartments that vended electricity')
            ->assertDontSee("Owner's Utility Summary")->assertDontSee('Report filters');

        $transactionPage = $this->get($transactions)->assertOk()->assertSee('Electricity transactions')
            ->assertSee('4 transactions')->assertSee('DECEMBER-PURCHASE')->assertDontSee('JANUARY-PURCHASE')
            ->assertDontSee('Total electricity vended')->assertDontSee('Apartments that vended electricity')
            ->assertDontSee('Report filters');
        $this->assertSame(4, $transactionPage->viewData('transactions')->total());

        $apartmentDetails = $this->get($apartments)->assertOk()
            ->assertSee('Apartments that vended electricity')->assertSee('2 apartments')
            ->assertSee('CM2 — Le-Maison')->assertSee('CM4 — Black-Onyx')
            ->assertSee('Commercial units')->assertSee('Boutique')->assertSee('Restaurant')
            ->assertSee('<dialog id="unit-history-dialog"', false)
            ->assertDontSee('DECEMBER-PURCHASE')->assertDontSee('Report filters');
        $totals = $apartmentDetails->viewData('apartmentsVended');
        $this->assertSame(['C2FLOOR1', 'C2FLOOR3'], $totals->keys()->all());
        $this->assertSame(2, $totals['C2FLOOR1']['transactions']);
        $this->assertEquals(2400, $totals['C2FLOOR1']['amount']);

        $registeredApartments = \App\Support\UtilityStats::UNITS;
        $withoutVending = $apartmentDetails->viewData('apartmentsWithoutVending');
        $this->assertSame(array_diff_key($registeredApartments, ['C2FLOOR1' => true, 'C2FLOOR3' => true]), $withoutVending);
        $apartmentDetails->assertSeeInOrder(['Apartments that vended electricity', 'CM4 — Black-Onyx', 'Apartments that did not vend electricity', 'Nor'])
            ->assertSee('20 apartments with no recorded purchases for this period');

        $commercialVending = $apartmentDetails->viewData('commercialVending');
        $this->assertSame(1, $commercialVending['BOUTIQUE']['transactions']);
        $this->assertFalse($commercialVending->has('RESTAURANT'));

        $historyUrl = static fn (string $account) => route('admin.utility-stats.unit-history', [
            'unit' => $account, 'end_date' => '2025-12-31',
        ]);
        foreach (['AFLOOR3', 'C2FLOOR1', 'BOUTIQUE', 'RESTAURANT'] as $account) {
            $apartmentDetails->assertSee($historyUrl($account));
        }
        $this->getJson($historyUrl('AFLOOR3'))->assertOk()->assertJsonStructure(['html'])->assertSeeInOrder(['NOR-LATEST', 'NOR-OLDER'])
            ->assertSee('10th October 2025')->assertDontSee('1st January 2026')->assertDontSee('BOUTIQUE-METER');
        $this->get($historyUrl('C2FLOOR1'))->assertOk()->assertSee('M-1')->assertSee('M-2');
        $this->get($historyUrl('BOUTIQUE'))->assertOk()->assertSee('BOUTIQUE-METER')->assertDontSee('RESTAURANT-METER');
        $this->get($historyUrl('RESTAURANT'))->assertOk()->assertSee('RESTAURANT-METER')->assertDontSee('BOUTIQUE-METER');
        $this->get($historyUrl('AFLOOR1'))->assertOk()->assertSee('No electricity purchases recorded through 31st December 2025.');
        $this->get($historyUrl('UNKNOWN'))->assertNotFound();
        $this->getJson(route('admin.utility-stats.unit-history', ['unit' => 'AFLOOR3', 'end_date' => '2025-02-30']))
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');

        $unit = route('admin.utility-stats.details', ['metric' => 'transactions'] + $month + [
            'start_date' => '2025-12-01', 'end_date' => '2025-12-31', 'unit' => 'C2FLOOR1',
        ]);
        $unitTransactions = $this->get($unit)->assertOk()->assertSee('CM2 — Le-Maison')
            ->assertDontSee('C2FLOOR3')->viewData('transactions');
        $this->assertSame(2, $unitTransactions->total());

        $empty = $this->get(route('admin.utility-stats.index', ['month' => '2025-11']))->assertOk();
        $this->assertSame(0, (int) $empty->viewData('monthly')->transactions);
        $this->assertSame(0, $empty->viewData('apartmentCount'));
        $emptyDetails = $this->get(route('admin.utility-stats.details', ['metric' => 'apartments', 'month' => '2025-11']))
            ->assertOk()->assertSee('No apartments had synced electricity purchases for this period.')
            ->assertSee('22 apartments with no recorded purchases for this period');
        $this->assertSame($registeredApartments, $emptyDetails->viewData('apartmentsWithoutVending'));
    }

    public function test_electricity_transactions_trim_readings_and_show_period_totals_across_pages(): void
    {
        $this->prepareElectricityReport();
        $purchase = [
            'account' => 'C2FLOOR3', 'external_label' => 'C2FLOOR3',
            'amount' => 1200.25, 'cost' => 1000.50, 'token_date' => '2026-12-02 12:00:00',
            'tariff' => 585, 'kwh' => 3917.5, 'raw_fields' => '{"fixture":"hidden payload"}',
        ];
        $rows = [];
        foreach (range(1, 41) as $id) {
            $rows[] = $purchase + ['source_key' => 'period-purchase-'.$id];
        }
        $rows[] = array_replace($purchase, ['source_key' => 'earlier-purchase', 'token_date' => '2026-11-30 23:59:59']);
        $rows[] = array_replace($purchase, ['source_key' => 'other-apartment', 'account' => 'C1FLOOR3', 'external_label' => 'C1FLOOR3']);
        DB::table('power_transactions')->insert($rows);

        $details = ['metric' => 'transactions', 'month' => '2026-12', 'unit' => 'C2FLOOR3'];
        foreach ([1 => 40, 2 => 1] as $page => $visible) {
            $response = $this->get(route('admin.utility-stats.details', $details + ['page' => $page]))
                ->assertOk()->assertSee('Period totals')
                ->assertSee('₦49,210.25')->assertSee('₦41,020.50')->assertSee('160,617.5')
                ->assertSee('<td>585</td>', false)->assertSee('<td>3,917.5</td>', false)
                ->assertDontSee('585.0000')->assertDontSee('<th>Details</th>', false)
                ->assertDontSee('hidden payload');
            $this->assertCount($visible, $response->viewData('transactions'));
        }

        $this->assertSame('585', \App\Support\UtilityStats::formatReading('585.0000'));
        $this->assertSame('585.125', \App\Support\UtilityStats::formatReading('585.1250'));
        $this->assertSame('0', \App\Support\UtilityStats::formatReading('0.0000'));
        $this->assertSame('—', \App\Support\UtilityStats::formatReading(null));
    }

    public function test_diesel_ajax_upload_updates_period_totals_and_keeps_receipt_private(): void
    {
        $this->prepareElectricityReport();
        $url = route('admin.utility-stats.diesel');
        $period = ['report_start_date' => '2026-03-01', 'report_end_date' => '2026-03-31'];
        $purchase = ['purchase_date' => '2026-03-06', 'total_cost' => 150, 'supplier' => 'Fixture'];
        $this->get(route('admin.utility-stats.create', ['start_date' => '2026-03-01', 'end_date' => '2026-03-31']))
            ->assertOk()->assertSee('Save Diesel Purchase')->assertSee('avm-utility-expenses.js', false);
        $this->postJson($url, $period + ['purchase_date' => '2026-03-06'])->assertUnprocessable()->assertJsonValidationErrors('total_cost');
        $this->postJson($url, $purchase + ['report_start_date' => '2026-03-01'])->assertUnprocessable()->assertJsonValidationErrors('report_end_date');
        $saved = $this->post($url, $period + $purchase + [
            'receipt' => UploadedFile::fake()->createWithContent('receipt.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=')),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('in_period', true)
            ->assertJsonPath('purchase.display_date', '6th March 2026')
            ->assertJsonPath('totals.diesel', 150)->assertJsonPath('totals.expenditure', 150)
            ->assertJsonPath('totals.balance', -150);
        $row = DB::table('power_diesel_purchases')->find($saved->json('purchase.id'));
        Storage::disk('local')->assertExists($row->receipt_path);
        $this->get($saved->json('purchase.receipt_url'))->assertOk()->assertDownload('receipt.png');
        $this->postJson($url, $period + ['purchase_date' => '2026-04-01', 'total_cost' => 50])
            ->assertCreated()->assertJsonPath('in_period', false)->assertJsonPath('totals.diesel', 150);
        $this->post($url, $purchase)->assertRedirect()->assertSessionHas('success', 'Diesel purchase saved.');
        $this->assertDatabaseCount('power_diesel_purchases', 3);
        auth()->logout();
        $this->getJson($saved->json('purchase.receipt_url'))->assertNotFound();
    }

    public function test_attaching_receipts_to_an_existing_estimate_returns_updated_previews_in_place(): void
    {
        $this->prepareElectricityReport();
        $estimate = DB::table('power_estimated_utility_bills')->insertGetId([
            'bill_date' => '2026-11-30', 'amount' => 1770000, 'description' => 'November estimate', 'unit' => 'DM1',
        ]);
        $parameters = ['kind' => 'estimated-electricity-bill', 'id' => $estimate];
        $attach = route('admin.utility-stats.expenses.attach', $parameters, false);
        $reportPage = route('admin.utility-stats.create', ['month' => '2026-11']);
        $this->get($reportPage)->assertOk()
            ->assertSee('method="POST" enctype="multipart/form-data" action="'.$attach.'"', false);

        $headers = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
        $this->post($attach, ['receipts' => [UploadedFile::fake()->create('invalid.txt')]], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('receipts.0');
        $this->assertSame([], Storage::disk('local')->files('utility-stats/expense-receipts'));

        $image = UploadedFile::fake()->image('estimate.png', 128, 128);
        $pdf = UploadedFile::fake()->createWithContent('estimate.pdf', "%PDF-1.4\n%%EOF\n");
        $response = $this->post($attach, ['receipts' => [$image, $pdf]], $headers)
            ->assertOk()->assertJsonPath('message', 'Receipts attached.');
        $html = $response->json('receipts_html');
        $this->assertStringContainsString('data-us-preview-image="estimate.png"', $html);
        $this->assertStringContainsString('estimate.pdf', $html);
        $this->assertStringContainsString('action="'.$attach.'"', $html);

        $this->get(route('admin.utility-stats.expenses.receipt', $parameters + ['preview' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('admin.utility-stats.expenses.receipt', $parameters + ['attachment' => 1, 'preview' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($reportPage)->assertOk()->assertSee('estimate.png')->assertSee('estimate.pdf');
        $this->assertDatabaseHas('power_estimated_utility_bills', ['id' => $estimate, 'amount' => 1770000]);
    }

    public function test_utility_expenses_accept_receipts_and_delete_only_the_selected_entry(): void
    {
        $this->prepareElectricityReport();
        $range = ['start_date' => '2026-03-01', 'end_date' => '2026-03-31'];
        $period = ['report_start_date' => $range['start_date'], 'report_end_date' => $range['end_date']];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
        $receipt = static fn ($name) => UploadedFile::fake()->createWithContent($name, $png);
        $bill = $this->post(route('admin.utility-stats.electricity-bill'), $period + [
            'bill_date' => '2026-03-06', 'amount' => 50, 'description' => 'EKEDC fixture',
            'receipts' => [$receipt('bill.png')],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('totals.bill', 50);
        $this->assertStringContainsString('data-us-preview-image="bill.png"', $bill->json('row_html'));
        $billPreviewUrl = $bill->json('bill.receipts.0.preview_url');
        $image = $this->get($billPreviewUrl)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', $image->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', $image->headers->get('Cache-Control'));
        $this->assertSame($png, $image->streamedContent());
        $billId = $bill->json('bill.id');

        $diesel = $this->post(route('admin.utility-stats.diesel'), $period + [
            'purchase_date' => '2026-03-06', 'total_cost' => 75,
            'receipts' => [
                UploadedFile::fake()->image('diesel-first.jpg', 1200, 1800),
                UploadedFile::fake()->image('diesel-second.png', 1700, 1000),
                UploadedFile::fake()->createWithContent('diesel-statement.pdf', "%PDF-1.4\n%%EOF\n"),
            ],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('totals.expenditure', 125);
        $this->assertStringContainsString('data-us-preview-image="diesel-first.jpg"', $diesel->json('row_html'));
        $this->assertStringContainsString('data-us-preview-image="diesel-second.png"', $diesel->json('row_html'));
        $this->get($diesel->json('purchase.receipts.1.url'))->assertDownload('diesel-second.png');
        $this->get($diesel->json('purchase.receipts.1.preview_url'))->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->post(route('admin.utility-stats.miscellaneous'), [
            'expense_date' => '2026-03-06',
            'items' => [
                ['description' => 'Repair fixture', 'amount' => 25, 'receipts' => [$receipt('repair.png')]],
                ['description' => 'Keep fixture', 'amount' => 10, 'receipts' => [$receipt('keep.png')]],
            ],
        ])->assertRedirect();
        $expense = DB::table('power_miscellaneous_expenses')->where('description', 'Repair fixture')->first();
        $other = DB::table('power_miscellaneous_expenses')->where('description', 'Keep fixture')->first();
        $billParameters = ['kind' => 'electricity-bill', 'id' => $billId];
        $miscParameters = ['kind' => 'miscellaneous', 'id' => $expense->id];
        $dieselParameters = ['kind' => 'diesel', 'id' => $diesel->json('purchase.id')];

        $this->post(route('admin.utility-stats.expenses.attach', $billParameters), [
            'receipts' => [$receipt('bill-later.png'), UploadedFile::fake()->createWithContent('statement.pdf', "%PDF-1.4\n%%EOF\n")],
        ])->assertRedirect()->assertSessionHas('success', 'Receipts attached.');
        $this->get($bill->json('bill.receipts.0.url'))->assertDownload('bill.png');
        $this->get(route('admin.utility-stats.expenses.receipt', $billParameters + ['attachment' => 1]))
            ->assertDownload('bill-later.png');
        $this->get(route('admin.utility-stats.expenses.receipt', $miscParameters))->assertDownload('repair.png');
        $this->get(route('admin.utility-stats.expenses.receipt', $billParameters + ['attachment' => 2]))->assertDownload('statement.pdf');
        $statementPreview = route('admin.utility-stats.expenses.receipt', $billParameters + ['attachment' => 2, 'preview' => 1]);
        $statement = $this->get($statementPreview)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline', $statement->headers->get('Content-Disposition'));
        $this->assertStringContainsString('private', $statement->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $statement->streamedContent());

        $this->get(route('admin.utility-stats.create', $range))->assertOk()
            ->assertSeeInOrder(['Electricity Bills', 'Diesel Purchases', 'Miscellaneous Expenses', 'Report filters'])
            ->assertSee('data-us-preview-image="bill-later.png"', false)
            ->assertSee('data-us-preview-image="diesel-first.jpg"', false)
            ->assertSee('data-us-preview-image="diesel-second.png"', false)
            ->assertSee('data-us-preview-image="repair.png"', false)
            ->assertSee('statement.pdf')->assertDontSee('data-us-preview-image="statement.pdf"', false)
            ->assertSee('id="us-receipt-dialog"', false)
            ->assertSee('Preview Report')->assertDontSee('Electricity by meter')->assertDontSee("Owner's Utility Summary");
        $billRow = DB::table('power_utility_bills')->find($billId);
        $dieselRow = DB::table('power_diesel_purchases')->find($dieselParameters['id']);
        foreach ([$billRow, $dieselRow, $expense] as $row) {
            Storage::disk('local')->assertExists($row->receipt_path);
        }

        $reportData = [
            'start' => $range['start_date'], 'end' => $range['end_date'], 'scope' => 'owner', 'unit' => null,
            'rows' => collect(), 'dieselRows' => collect([$dieselRow]), 'miscRows' => collect(), 'billRows' => collect(),
            'estimatedBillRows' => collect(),
        ];
        $reportHtml = view('admin.power-stats.pdf', $reportData)->render();
        foreach (['diesel-first.jpg', 'diesel-second.png', 'diesel-statement.pdf'] as $filename) {
            $this->assertStringContainsString('<div>'.$filename.'</div>', $reportHtml);
        }
        $this->assertStringContainsString('alt="diesel-first.jpg" width="300" height="450"', $reportHtml);
        $this->assertStringContainsString('alt="diesel-second.png" width="765" height="450"', $reportHtml);
        $this->assertStringNotContainsString('alt="diesel-statement.pdf"', $reportHtml);
        $preview = $this->get(route('admin.utility-stats.reports.preview', $range + ['scope' => 'owner']))->assertOk();
        $this->assertStringStartsWith('%PDF', $preview->getContent());
        if ($directory = getenv('AVM_TEST_PDF_DIR')) {
            file_put_contents($directory.'/diesel-receipts.pdf', $preview->getContent());
        }

        $this->deleteJson(route('admin.utility-stats.expenses.delete', $billParameters), $period)
            ->assertOk()->assertJsonPath('totals.expenditure', 110);
        $this->deleteJson(route('admin.utility-stats.expenses.delete', $dieselParameters), $period)
            ->assertOk()->assertJsonPath('totals.expenditure', 35);
        $this->deleteJson(route('admin.utility-stats.expenses.delete', $miscParameters), $period)
            ->assertOk()->assertJsonPath('totals.expenditure', 10);
        $this->assertDatabaseMissing('power_utility_bills', ['id' => $billId]);
        $this->assertDatabaseMissing('power_diesel_purchases', ['id' => $dieselParameters['id']]);
        $this->assertDatabaseMissing('power_miscellaneous_expenses', ['id' => $expense->id]);
        $this->assertDatabaseHas('power_miscellaneous_expenses', ['id' => $other->id]);
        Storage::disk('local')->assertExists($other->receipt_path);
        foreach ([$billRow, $dieselRow, $expense] as $row) {
            foreach (\App\Support\UtilityExpenseReceipts::forExpense($row) as $file) {
                Storage::disk('local')->assertMissing($file['path']);
            }
        }

        auth()->logout();
        $this->getJson($statementPreview)->assertNotFound();
        foreach ([[], ['preview' => 1]] as $query) {
            $this->getJson(route('admin.utility-stats.expenses.receipt', ['kind' => 'miscellaneous', 'id' => $other->id] + $query))
                ->assertNotFound();
        }
    }

    public function test_utility_report_preview_returns_the_pdf_before_a_report_is_saved(): void
    {
        $this->prepareElectricityReport();
        DB::table('power_transactions')->insert([
            'source_key' => 'preview-fixture', 'token_date' => '2026-03-15 12:00:00',
            'account' => 'AFLOOR1', 'amount' => 1200, 'kwh' => 2.5,
        ]);
        $range = ['scope' => 'apartment', 'unit' => 'AFLOOR1', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31'];

        $preview = $this->get(route('admin.utility-stats.reports.preview', $range))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('inline', $preview->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $preview->getContent());
        $this->assertDatabaseCount('power_saved_reports', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('utility-stats/generated'));
        $this->getJson(route('admin.utility-stats.reports.preview', array_replace($range, ['end_date' => '2026-02-01'])))
            ->assertUnprocessable()->assertJsonValidationErrors('end_date');

        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect(route('admin.utility-stats.index'));
        $this->assertDatabaseHas('power_saved_reports', [
            'scope' => 'apartment', 'unit' => 'AFLOOR1', 'transaction_count' => 1, 'electricity_vended' => 1200,
        ]);
    }

    public function test_apartment_electricity_pdfs_include_ledger_balance_and_year_to_date_credits(): void
    {
        $this->prepareElectricityReport();
        $history = [];
        $this->importer([['total' => 1, 'records' => 9, 'rows' => [
            $this->row(1, ['debit' => '1250.00']),
            $this->row(2, ['credit' => '1000.50', 'tstamp' => '2026-03-31 23:59:59']),
            $this->row(3, ['debit' => '9000.00', 'tstamp' => '2026-04-01 00:00:00']),
            $this->row(4, ['acctid' => 'C2FLOOOR1', 'credit' => '500.00']),
            $this->row(5, ['debit' => '8000.00', 'tstamp' => '2026-02-28 23:59:59']),
            $this->row(6, ['credit' => '200.00', 'tstamp' => '2026-01-01 00:00:00']),
            $this->row(7, ['credit' => '300.00', 'tstamp' => '2026-02-28 23:59:59']),
            $this->row(8, ['credit' => '400.00', 'tstamp' => '2026-04-01 00:00:00']),
            $this->row(9, ['credit' => '500.00', 'tstamp' => '2025-12-31 23:59:59']),
        ]]], $history)->import();
        $capturedBalances = [];
        \Illuminate\Support\Facades\View::composer('admin.power-stats.pdf', function ($view) use (&$capturedBalances) {
            $serviceCharge = $view->getData()['serviceCharge'];
            $capturedBalances[] = [$serviceCharge->net, (float) $serviceCharge->year_to_date_credits];
        });
        $range = ['start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'scope' => 'apartment'];
        $this->post(route('admin.utility-stats.reports.store'), $range + ['unit' => 'AFLOOR1'])
            ->assertRedirect(route('admin.utility-stats.index'));
        $report = DB::table('power_saved_reports')->first();
        $owed = Storage::disk('local')->get($report->file_path);
        $credit = $this->get(route('admin.utility-stats.pdf', $range + ['unit' => 'C2FLOOOR1']))->assertOk()->getContent();
        $empty = $this->get(route('admin.utility-stats.pdf', $range + ['unit' => 'AFLOOR3']))->assertOk()->getContent();
        $this->assertSame([[15849.5, 1500.5], [-500.0, 500.0], [0, 0.0]], $capturedBalances);
        foreach (compact('owed', 'credit', 'empty') as $name => $pdf) {
            $this->assertStringStartsWith('%PDF', $pdf);
            if ($directory = getenv('AVM_TEST_PDF_DIR')) file_put_contents($directory.'/electricity-'.$name.'.pdf', $pdf);
        }
    }

    public function test_apartment_electricity_pdf_shows_only_its_transactions_for_the_report_period(): void
    {
        $this->prepareElectricityReport();
        $purchase = [
            'account' => 'C2FLOOR3',
            'external_label' => 'C2FLOOR3',
            'meter_number' => '001',
            'token_date' => '2025-12-29 13:14:25',
            'amount' => 1200,
            'cost' => 1000,
            'kwh' => 25,
        ];
        DB::table('power_transactions')->insert([
            array_replace($purchase, ['source_key' => 'black-onyx-december', 'payment_ref' => 'BLACK-ONYX-DECEMBER']),
            array_replace($purchase, ['source_key' => 'black-onyx-january', 'payment_ref' => 'BLACK-ONYX-JANUARY', 'token_date' => '2026-01-01 00:00:00']),
            array_replace($purchase, ['source_key' => 'other-apartment', 'payment_ref' => 'OTHER-APARTMENT', 'account' => 'C1FLOOR3', 'external_label' => 'C1FLOOR3']),
        ]);
        $rendered = [];
        \Illuminate\Support\Facades\View::composer('admin.power-stats.pdf', function ($view) use (&$rendered) {
            $rendered[] = $view->getData();
        });

        $range = ['start_date' => '2025-12-01', 'end_date' => '2025-12-31', 'scope' => 'apartment', 'unit' => 'C2FLOOR3'];
        $this->post(route('admin.utility-stats.reports.store'), $range)
            ->assertRedirect(route('admin.utility-stats.index'));
        $emptyRange = array_replace($range, ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']);
        $response = $this->get(route('admin.utility-stats.pdf', $emptyRange))->assertOk();

        [$historical, $empty] = $rendered;
        $this->assertSame(['BLACK-ONYX-DECEMBER'], $historical['rows']->pluck('payment_ref')->all());
        $this->assertTrue($empty['rows']->isEmpty());
        $historicalHtml = view('admin.power-stats.pdf', $historical)->render();
        $this->assertStringContainsString('Electricity Transactions', $historicalHtml);
        $this->assertStringContainsString('BLACK-ONYX-DECEMBER', $historicalHtml);
        $this->assertStringContainsString('29th December 2025, 1:14:25 PM', $historicalHtml);
        $this->assertStringContainsString('₦1,200.00', $historicalHtml);
        $emptyHtml = view('admin.power-stats.pdf', $empty)->render();
        $this->assertStringContainsString('No synced electricity transactions were found for this apartment for 1st - 31st December 2026.', $emptyHtml);
        if ($directory = getenv('AVM_TEST_PDF_DIR')) {
            $path = DB::table('power_saved_reports')->value('file_path');
            file_put_contents($directory.'/black-onyx-with-electricity.pdf', Storage::disk('local')->get($path));
            file_put_contents($directory.'/black-onyx-empty-electricity.pdf', $response->getContent());
        }
    }

    public function test_apartment_miscellaneous_expenses_are_saved_in_batches_and_scoped_to_the_report(): void
    {
        $url = route('admin.apartment-report-expenses.store');
        $range = ['scope' => 'apartment', 'unit' => 'AFLOOR1', 'start_date' => '2026-03-01', 'end_date' => '2026-03-31'];
        $expense = ['description' => 'Lift inspection', 'amount' => '12000.50'];
        $this->postJson($url, $range + ['items' => [$expense]])->assertNotFound();
        $this->prepareElectricityReport();
        $this->postJson($url, $range + ['items' => [
            $expense + ['expense_date' => '2026-03-01'],
            ['description' => 'Missing date', 'amount' => '25.00'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('items.1.expense_date');
        $this->postJson($url, $range + ['items' => [$expense + ['expense_date' => '2026-04-01']]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.expense_date');
        $this->assertDatabaseCount('apartment_miscellaneous_expenses', 0);
        DB::table('apartment_miscellaneous_expenses')->insert([
            $expense + ['apartment_key' => 'AFLOOR3', 'expense_date' => '2026-03-31'],
            ['description' => 'Prior month', 'amount' => '999.00', 'apartment_key' => 'AFLOOR1', 'expense_date' => '2026-02-28'],
        ]);
        $saved = $this->postJson($url, $range + ['items' => [
            $expense + ['expense_date' => '2026-03-01'],
            ['description' => 'Plumbing supplies', 'amount' => '4250.00', 'expense_date' => '2026-03-31'],
        ]])->assertCreated()->assertJsonCount(2, 'rows')->assertJsonPath('total', 16250.5);
        $saved->assertJsonPath('rows.1.description', 'Plumbing supplies');
        $this->assertDatabaseCount('power_miscellaneous_expenses', 0);

        $this->get(route('admin.utility-stats.create', $range))->assertOk()
            ->assertSee('data-apartment-expense-form', false)->assertSee('Lift inspection')->assertDontSee('Prior month');
        $_SERVER['REQUEST_URI'] = '/admin/service-charge/create';
        $this->get(route('admin.service-charge.create', $range))->assertOk()
            ->assertSee('Plumbing supplies')->assertSee('16,250.50')->assertDontSee('Prior month');
        foreach (['utility-stats' => 'power_saved_reports', 'service-charge' => 'service_charge_saved_reports'] as $module => $table) {
            $this->post(route('admin.'.$module.'.reports.store'), $range)->assertRedirect(route('admin.'.$module.'.index'));
            $pdf = Storage::disk('local')->get(DB::table($table)->value('file_path'));
            $this->assertStringStartsWith('%PDF', $pdf);
            if ($directory = getenv('AVM_TEST_PDF_DIR')) file_put_contents($directory.'/'.$module.'-expenses.pdf', $pdf);
        }
    }

    public function test_deleting_owner_report_preserves_its_source_records_and_receipts(): void
    {
        $this->prepareElectricityReport();
        $range = ['start_date' => '2026-03-01', 'end_date' => '2026-03-31'];
        $report = ['title' => 'Fixture', 'scope' => 'owner'] + $range;
        $id = DB::table('power_saved_reports')->insertGetId($report + ['file_path' => 'target.pdf']);
        $other = DB::table('power_saved_reports')->insertGetId($report + ['file_path' => 'overlapping.pdf']);
        foreach (['target.pdf', 'overlapping.pdf', 'diesel/a.png', 'diesel/keep.png', 'misc/a.png', 'misc/keep.png'] as $path) {
            Storage::disk('local')->put($path, 'fixture');
        }
        DB::table('power_diesel_purchases')->insert([
            ['purchase_date' => '2026-03-31', 'total_cost' => 5, 'receipt_path' => 'diesel/a.png'],
            ['purchase_date' => '2026-04-01', 'total_cost' => 6, 'receipt_path' => 'diesel/keep.png'],
        ]);
        DB::table('power_miscellaneous_expenses')->insert([
            ['expense_date' => '2026-03-01', 'amount' => 5, 'description' => 'Remove', 'receipt_path' => 'misc/a.png'],
            ['expense_date' => '2026-02-28', 'amount' => 6, 'description' => 'Keep', 'receipt_path' => 'misc/keep.png'],
        ]);
        DB::table('power_utility_bills')->insert(['bill_date' => '2026-03-15', 'amount' => 10]);
        DB::table('power_transactions')->insert(['source_key' => 'fixture', 'token_date' => '2026-03-15 12:00:00']);
        DB::table('apartment_miscellaneous_expenses')->insert(['apartment_key' => 'AFLOOR1', 'expense_date' => '2026-03-01', 'description' => 'Apartment expense', 'amount' => 4]);

        $this->delete(route('admin.utility-stats.reports.delete', $id))->assertRedirect(route('admin.utility-stats.index'))
            ->assertSessionHas('success', 'Saved report deleted. Its source records and receipts are still saved.');
        $this->assertDatabaseMissing('power_saved_reports', ['id' => $id]);
        $this->assertDatabaseHas('power_saved_reports', ['id' => $other]);
        $this->assertDatabaseCount('power_diesel_purchases', 2);
        $this->assertDatabaseCount('power_miscellaneous_expenses', 2);
        $this->assertDatabaseCount('power_utility_bills', 1);
        $this->assertDatabaseCount('power_transactions', 1);
        $this->assertDatabaseCount('apartment_miscellaneous_expenses', 1);
        Storage::disk('local')->assertMissing('target.pdf');
        Storage::disk('local')->assertExists(['overlapping.pdf', 'diesel/a.png', 'misc/a.png', 'diesel/keep.png', 'misc/keep.png']);
    }

    public function test_deleting_an_apartment_electricity_report_keeps_its_expenses(): void
    {
        $this->prepareElectricityReport();
        $range = ['start_date' => '2026-03-01', 'end_date' => '2026-03-31', 'title' => 'Fixture'];
        $other = DB::table('power_saved_reports')->insertGetId($range + ['scope' => 'all_apartments', 'file_path' => 'all.pdf']);
        DB::table('apartment_miscellaneous_expenses')->insert([
            ['apartment_key' => 'AFLOOR1', 'expense_date' => '2026-03-01', 'description' => 'March expense', 'amount' => 5],
            ['apartment_key' => 'AFLOOR3', 'expense_date' => '2026-03-01', 'description' => 'Other apartment', 'amount' => 5],
            ['apartment_key' => 'AFLOOR1', 'expense_date' => '2026-04-01', 'description' => 'April expense', 'amount' => 5],
        ]);
        $this->delete(route('admin.utility-stats.reports.delete', $other))->assertRedirect();
        $this->assertDatabaseCount('apartment_miscellaneous_expenses', 3);

        foreach (['utility-stats' => 'power_saved_reports', 'service-charge' => 'service_charge_saved_reports'] as $module => $table) {
            $summary = $module === 'service-charge' ? ['total_billed' => 0, 'payments_received' => 0, 'net_movement' => 0] : [];
            $id = DB::table($table)->insertGetId($range + ['scope' => 'apartment', 'unit' => 'AFLOOR1', 'file_path' => 'apartment.pdf', 'transaction_count' => 0] + $summary);
            Storage::disk('local')->put('apartment.pdf', 'fixture');
            $this->delete(route('admin.'.$module.'.reports.delete', $id))->assertRedirect(route('admin.'.$module.'.index'));
            $this->assertDatabaseMissing($table, ['id' => $id]);
            Storage::disk('local')->assertMissing('apartment.pdf');
            if ($module === 'utility-stats') {
                $this->assertDatabaseHas('apartment_miscellaneous_expenses', ['apartment_key' => 'AFLOOR1', 'expense_date' => '2026-03-01']);
                $this->assertDatabaseCount('apartment_miscellaneous_expenses', 3);
            } else {
                $this->assertDatabaseMissing('apartment_miscellaneous_expenses', ['apartment_key' => 'AFLOOR1', 'expense_date' => '2026-03-01']);
                $this->assertDatabaseCount('apartment_miscellaneous_expenses', 2);
            }
        }
    }

    public function test_apartment_expense_migration_can_finish_an_existing_table(): void
    {
        \Illuminate\Support\Facades\Schema::table('apartment_miscellaneous_expenses', function ($table) {
            $table->dropIndex('apartment_misc_unit_date_idx');
        });
        $expense = ['apartment_key' => 'AFLOOR1', 'expense_date' => '2026-03-06', 'description' => 'Keep existing expense', 'amount' => 5];
        DB::table('apartment_miscellaneous_expenses')->insert($expense);
        $migration = require database_path('migrations/2026_12_02_230000_create_apartment_miscellaneous_expenses_table.php');
        $migration->up();
        $migration->up();
        $indexes = DB::connection()->getDoctrineSchemaManager()->listTableIndexes('apartment_miscellaneous_expenses');
        $this->assertArrayHasKey('apartment_misc_unit_date_idx', $indexes);
        $this->assertDatabaseHas('apartment_miscellaneous_expenses', $expense);
    }

    public function test_service_charge_balance_ignores_report_dates_and_preserves_period_totals(): void
    {
        $this->prepareElectricityReport();
        $history=[];
        $this->importer([['total'=>1,'records'=>4,'rows'=>[
            $this->row(101,['debit'=>'8000.00','tstamp'=>'2026-02-01 00:00:00']),
            $this->row(102,['debit'=>'1250.00']),
            $this->row(103,['credit'=>'1000.00','tstamp'=>'2026-04-01 00:00:00']),
            $this->row(104,['acctid'=>'AFLOOR3','debit'=>'3000.00','tstamp'=>'2026-01-01 00:00:00']),
        ]]],$history)->import();
        $range=['start_date'=>'2026-03-01','end_date'=>'2026-03-31'];
        $_SERVER['REQUEST_URI']='/admin/service-charge/create';
        $this->get(route('admin.service-charge.create',$range+['scope'=>'apartment','unit'=>'AFLOOR1']))
            ->assertOk()->assertViewHas('summary',function ($summary) {
                return $summary['balance'] === 8250.0 && $summary['billed'] === 1250.0 && $summary['paid'] === 0.0;
            });
        $this->get(route('admin.service-charge.create',$range))->assertOk()->assertViewHas('breakdown',function ($rows) {
            $oldOnly=$rows->firstWhere('apartment_key','AFLOOR3');
            return $oldOnly && $oldOnly->transaction_count === 0 && $oldOnly->balance === 3000.0;
        });
        $this->post(route('admin.service-charge.reports.store'),$range+['scope'=>'apartment','unit'=>'AFLOOR1'])->assertRedirect();
        $report=DB::table('service_charge_saved_reports')->first();
        $this->assertSame(8250.0,(float)$report->outstanding_balance);
        $this->assertSame(1250.0,(float)$report->total_billed);
        if ($directory=getenv('AVM_TEST_PDF_DIR')) file_put_contents($directory.'/service-charge-balance.pdf',Storage::disk('local')->get($report->file_path));
    }

    public function test_yearly_electricity_report_uses_saved_owner_results_through_today(): void
    {
        $this->prepareElectricityReport();
        (require database_path('migrations/2026_12_14_000001_add_yearly_summary_to_power_saved_reports.php'))->up();
        DB::table('power_transactions')->insert([
            ['source_key' => 'old', 'token_date' => '2025-12-31 23:59:59', 'amount' => 999, 'account' => 'AFLOOR1', 'tariff' => 500],
            ['source_key' => 'jan', 'token_date' => '2026-01-01 00:00:00', 'amount' => 100, 'account' => 'AFLOOR1', 'tariff' => 585],
            ['source_key' => 'today', 'token_date' => '2026-12-14 00:00:00', 'amount' => 55.75, 'account' => 'BOUTIQUE', 'tariff' => 600],
            ['source_key' => 'future', 'token_date' => '2026-12-15 00:00:00', 'amount' => 999, 'account' => 'RESTAURANT', 'tariff' => 600],
        ]);
        DB::table('power_utility_bills')->insert(['bill_date' => '2026-01-01', 'amount' => 30.22]);
        DB::table('power_diesel_purchases')->insert(['purchase_date' => '2026-02-15', 'total_cost' => 175.80]);
        DB::table('power_miscellaneous_expenses')->insert(['expense_date' => '2026-12-14', 'description' => 'Maintenance', 'amount' => 10.50]);
        DB::table('power_estimated_utility_bills')->insert([
            ['bill_date' => '2026-01-12', 'amount' => 25.55],
            ['bill_date' => '2026-12-14', 'amount' => 5.05],
            ['bill_date' => '2026-12-15', 'amount' => 999],
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 23:30:00', 'UTC'));
        try {
            $this->postJson(route('admin.utility-stats.yearly.store'), [])
                ->assertUnprocessable()->assertJsonValidationErrors('yearly_start_date');
            $this->assertDatabaseCount('power_saved_reports', 0);
            $this->post(route('admin.utility-stats.reports.store'), [
                'scope' => 'owner', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31',
            ])->assertRedirect();
            $this->post(route('admin.utility-stats.reports.store'), [
                'scope' => 'owner', 'start_date' => '2026-02-01', 'end_date' => '2026-02-28',
            ])->assertRedirect();
            $this->post(route('admin.utility-stats.reports.store'), [
                'scope' => 'all_apartments', 'start_date' => '2026-12-01', 'end_date' => '2026-12-14',
            ])->assertRedirect();
            $this->get(route('admin.utility-stats.index', ['month' => '2025-10']))
                ->assertOk()->assertSee('Generate Yearly Report')
                ->assertSee('name="yearly_start_date" value="2026-01-01"', false)
                ->assertSee('name="yearly_end_date" value="2026-12-14"', false);
            DB::table('power_transactions')->where('source_key', 'jan')->update(['tariff' => 620]);
            $created = $this->post(route('admin.utility-stats.yearly.store'), ['month' => '2025-10']);
        } finally {
            CarbonImmutable::setTestNow();
        }

        $report = DB::table('power_saved_reports')->where('scope', 'yearly')->first();
        $url = route('admin.utility-stats.yearly.show', $report->id);
        $created->assertRedirect($url);
        $this->assertSame('yearly', $report->scope);
        $this->assertSame('2026 Year-to-Date Electricity Report Summary', $report->title);
        $summary = json_decode($report->yearly_summary, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('2026-01-01', $summary['start']);
        $this->assertSame('2026-12-14', $summary['end']);
        $this->assertSame(['2026-01', '2026-02'], array_column($summary['months'], 'month'));
        $this->assertEquals(['min' => 585, 'max' => 585], $summary['months'][0]['tariff_range']);
        $this->assertSame(['min' => null, 'max' => null], $summary['months'][1]['tariff_range']);
        $this->assertSame(95.33, $summary['months'][0]['balance']);
        $this->assertSame(-175.8, $summary['months'][1]['balance']);
        $this->assertSame(1, $summary['totals']['transactions']);
        $this->assertSame(125.55, $summary['totals']['revenue']);
        $this->assertSame(206.02, $summary['totals']['expenses']);
        $this->assertSame(-80.47, $summary['totals']['balance']);

        DB::table('power_transactions')->where('source_key', 'jan')->update(['amount' => 2000]);
        $this->get($url)->assertOk()->assertSee('1st January 2026 - 14th December 2026')
            ->assertSeeInOrder(['Tariff (₦/kWh)', 'Revenue', 'Eko Power', 'Diesel', 'Miscellaneous', 'Total expenses', 'Balance'])
            ->assertSeeInOrder(['January 2026', '585', '₦125.55', '₦30.22', '₦0.00', '₦30.22', '₦95.33'])
            ->assertSeeInOrder(['February 2026', '₦0.00', '₦0.00', '₦175.80', '₦175.80', '-₦175.80'])
            ->assertSee('class="utility-profit">₦95.33', false)
            ->assertSee('class="utility-loss">-₦175.80', false)
            ->assertSee('class="utility-loss">-₦80.47', false)
            ->assertSee('class="yearly-result utility-loss">Facility electricity result', false)
            ->assertSeeInOrder(['January 2026', 'February 2026', 'Year-to-date total', 'Loss ₦80.47'])
            ->assertDontSee('<th scope="row">December 2026</th>', false);
        $this->get(route('admin.utility-stats.index', ['scope' => 'yearly']))->assertOk()
            ->assertSee('2026 Year-to-Date Electricity Report Summary')->assertSee('-80.47');
        $this->get(route('admin.utility-stats.reports.download', $report->id))
            ->assertDownload('utility-stats-yearly-2026-01-01-to-2026-12-14-'.$report->id.'.pdf');
        $pdf = Storage::disk('local')->get($report->file_path);
        $this->assertStringStartsWith('%PDF', $pdf);
        if ($directory = getenv('AVM_TEST_PDF_DIR')) {
            file_put_contents($directory.'/yearly-electricity.pdf', $pdf);
        }
        $this->delete(route('admin.utility-stats.reports.delete', $report->id))->assertRedirect();
        Storage::disk('local')->assertMissing($report->file_path);
        $this->assertDatabaseCount('power_saved_reports', 3);
        $this->assertDatabaseCount('power_transactions', 4);
        $this->assertDatabaseCount('power_diesel_purchases', 1);
        $this->assertDatabaseCount('power_miscellaneous_expenses', 1);
        $this->assertDatabaseCount('power_utility_bills', 1);
        $this->assertDatabaseCount('power_estimated_utility_bills', 3);
    }

    public function test_yearly_report_adds_december_only_after_its_owner_report_is_saved(): void
    {
        $this->prepareElectricityReport();
        (require database_path('migrations/2026_12_14_000001_add_yearly_summary_to_power_saved_reports.php'))->up();
        DB::table('power_transactions')->insert([
            ['source_key' => 'november', 'token_date' => '2025-11-12 08:00:00', 'amount' => 15234000],
            ['source_key' => 'december', 'token_date' => '2025-12-02 08:00:00', 'amount' => 15503334],
        ]);
        DB::table('power_utility_bills')->insert(['bill_date' => '2025-11-30', 'amount' => 9986823]);
        DB::table('power_estimated_utility_bills')->insert(['bill_date' => '2025-11-12', 'amount' => 3270000]);
        DB::table('power_miscellaneous_expenses')->insert([
            'expense_date' => '2025-11-12', 'description' => 'Maintenance', 'amount' => 12245000,
        ]);
        $this->post(route('admin.utility-stats.reports.store'), [
            'scope' => 'owner', 'start_date' => '2025-11-01', 'end_date' => '2025-11-30',
        ])->assertRedirect();
        $owner = DB::table('power_saved_reports')->first();

        DB::table('power_utility_bills')->insert(['bill_date' => '2025-11-30', 'amount' => 17719000]);
        DB::table('power_diesel_purchases')->insert(['purchase_date' => '2025-11-13', 'total_cost' => 13890000]);
        $archived = DB::table('power_diesel_purchases')->insertGetId(['purchase_date' => '2025-12-01', 'total_cost' => 9000000]);
        DB::table('power_report_entries')->insert(['scope' => 'owner', 'kind' => 'diesel', 'entry_id' => $archived]);
        DB::table('power_diesel_purchases')->insert([
            ['purchase_date' => '2025-12-14', 'total_cost' => 9000000],
            ['purchase_date' => '2025-12-16', 'total_cost' => 1000000],
        ]);
        $created = $this->post(route('admin.utility-stats.yearly.store'), [
            'yearly_start_date' => '2025-11-01', 'yearly_end_date' => '2025-12-15',
        ]);

        $report = DB::table('power_saved_reports')->where('scope', 'yearly')->first();
        $url = route('admin.utility-stats.yearly.show', $report->id);
        $created->assertRedirect($url);
        $this->get($url)->assertOk()
            ->assertSeeInOrder(['November 2025', '₦18,504,000.00', '₦9,986,823.00', '₦0.00', '₦12,245,000.00', '₦22,231,823.00', '-₦3,727,823.00',
                'Period total', '₦18,504,000.00', '₦12,245,000.00', '₦22,231,823.00', '-₦3,727,823.00'])
            ->assertDontSee('₦9,000,000.00')->assertDontSee('₦15,503,334.00');
        $this->assertEquals(9986823, $report->bill_total);
        $this->assertEquals(0, $report->diesel_total);
        $this->assertDatabaseCount('power_diesel_purchases', 4);
        Storage::disk('local')->assertExists([$owner->file_path, $report->file_path]);
        if ($directory = getenv('AVM_TEST_PDF_DIR')) {
            file_put_contents($directory.'/saved-owner-yearly.pdf', Storage::disk('local')->get($report->file_path));
        }

        $this->post(route('admin.utility-stats.reports.store'), [
            'scope' => 'owner', 'start_date' => '2025-12-01', 'end_date' => '2025-12-15',
        ])->assertRedirect();
        $this->post(route('admin.utility-stats.yearly.store'), [
            'yearly_start_date' => '2025-11-01', 'yearly_end_date' => '2025-12-15',
        ])->assertRedirect();
        $updated = DB::table('power_saved_reports')->where('scope', 'yearly')->latest('id')->first();
        $this->get(route('admin.utility-stats.yearly.show', $updated->id))->assertOk()
            ->assertSeeInOrder(['1st - 15th December 2025', '₦15,503,334.00', '₦0.00', '₦9,000,000.00', '₦9,000,000.00', '₦6,503,334.00',
                'Period total', '₦34,007,334.00', '₦31,231,823.00', '₦2,775,511.00']);
        $this->get($url)->assertOk()->assertDontSee('₦9,000,000.00');
    }

    public function test_yearly_reports_accept_prior_years_and_respect_partial_month_boundaries(): void
    {
        $this->prepareElectricityReport();
        (require database_path('migrations/2026_12_14_000001_add_yearly_summary_to_power_saved_reports.php'))->up();
        DB::table('power_transactions')->insert([
            ['source_key' => 'before-range', 'token_date' => '2024-12-19 23:59:59', 'amount' => 999, 'tariff' => 900],
            ['source_key' => 'start-day', 'token_date' => '2024-12-20 00:00:00', 'amount' => 100, 'tariff' => 560.5],
            ['source_key' => 'second-rate', 'token_date' => '2024-12-31 23:59:59', 'amount' => 0, 'tariff' => 585],
            ['source_key' => 'end-day', 'token_date' => '2025-02-10 23:59:59', 'amount' => 300, 'tariff' => 575.125],
            ['source_key' => 'after-range', 'token_date' => '2025-02-11 00:00:00', 'amount' => 999, 'tariff' => 950],
        ]);
        DB::table('power_estimated_utility_bills')->insert(['bill_date' => '2024-12-21', 'amount' => 40]);
        DB::table('power_utility_bills')->insert(['bill_date' => '2024-12-20', 'amount' => 180]);
        DB::table('power_diesel_purchases')->insert(['purchase_date' => '2025-02-10', 'total_cost' => 100]);
        $store = route('admin.utility-stats.yearly.store');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 08:00:00', 'Africa/Lagos'));
        try {
            $this->postJson($store, ['yearly_start_date' => '2025-02-10', 'yearly_end_date' => '2024-12-20'])
                ->assertUnprocessable()->assertJsonValidationErrors('yearly_end_date');
            $this->postJson($store, ['yearly_start_date' => '2026-01-01', 'yearly_end_date' => '2026-12-16'])
                ->assertUnprocessable()->assertJsonValidationErrors('yearly_end_date');
            $this->postJson($store, ['yearly_start_date' => '2025-02-30', 'yearly_end_date' => '2025-03-02'])
                ->assertUnprocessable()->assertJsonValidationErrors('yearly_start_date');
            $this->assertDatabaseCount('power_saved_reports', 0);

            $ownerStore = route('admin.utility-stats.reports.store');
            $this->post($ownerStore, ['scope' => 'owner', 'start_date' => '2024-12-20', 'end_date' => '2024-12-31'])->assertRedirect();
            $this->post($ownerStore, ['scope' => 'owner', 'start_date' => '2025-02-01', 'end_date' => '2025-02-10'])->assertRedirect();
            $this->post($ownerStore, ['scope' => 'owner', 'start_date' => '2025-01-01', 'end_date' => '2025-01-31'])->assertRedirect();
            DB::table('power_saved_reports')->where('start_date', '2024-12-20')->update(['vending_tariff_range' => null]);
            $this->postJson($store, ['yearly_start_date' => '2025-02-01', 'yearly_end_date' => '2025-02-09'])
                ->assertUnprocessable()->assertJsonValidationErrors('yearly_start_date');
            $created = $this->post($store, ['yearly_start_date' => '2024-12-20', 'yearly_end_date' => '2025-02-10']);
            $report = DB::table('power_saved_reports')->where('scope', 'yearly')->first();
            $url = route('admin.utility-stats.yearly.show', $report->id);
            $created->assertRedirect($url);
            $this->assertSame('2024-12-20', $report->start_date);
            $this->assertSame('2025-02-10', $report->end_date);
            $summary = json_decode($report->yearly_summary, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(['2024-12', '2025-01', '2025-02'], array_column($summary['months'], 'month'));
            $this->assertEquals(['min' => 560.5, 'max' => 585], $summary['months'][0]['tariff_range']);
            $this->assertEquals(['min' => 575.125, 'max' => 575.125], $summary['months'][2]['tariff_range']);
            $this->assertSame(3, $summary['totals']['transactions']);
            $this->assertEquals(440, $summary['totals']['revenue']);
            $this->assertEquals(280, $summary['totals']['expenses']);
            $this->assertEquals(160, $summary['totals']['balance']);
            $this->get($url)->assertOk()
                ->assertSeeInOrder(['2024 to 2025 Electricity Summary', '20th - 31st December 2024', '560.5', '– 585',
                    'January 2025', '1st - 10th February 2025', '575.125', 'Period total', 'Profit ₦160.00'])
                ->assertSee('class="utility-loss">-₦40.00', false)
                ->assertSee('class="utility-profit">₦200.00', false)
                ->assertSee('class="yearly-result utility-profit"', false);
            $this->get(route('admin.utility-stats.reports.download', $report->id))
                ->assertDownload('utility-stats-yearly-2024-12-20-to-2025-02-10-'.$report->id.'.pdf');
            if ($directory = getenv('AVM_TEST_PDF_DIR')) {
                file_put_contents($directory.'/historic-electricity.pdf', Storage::disk('local')->get($report->file_path));
            }

            DB::table('power_transactions')->insert([
                ['source_key' => 'annual-march', 'token_date' => '2025-03-12 09:00:00', 'amount' => 500123400.75],
                ['source_key' => 'annual-december', 'token_date' => '2025-12-12 09:00:00', 'amount' => 81000300.25],
            ]);
            DB::table('power_utility_bills')->insert(['bill_date' => '2025-12-31', 'amount' => 200123400.50]);
            DB::table('power_diesel_purchases')->insert(['purchase_date' => '2025-12-31', 'total_cost' => 75000400.25]);
            DB::table('power_miscellaneous_expenses')->insert([
                'expense_date' => '2025-12-13', 'description' => 'Maintenance', 'amount' => 5000500.75,
            ]);
            foreach (range(3, 12) as $month) {
                $period = CarbonImmutable::create(2025, $month, 1);
                $this->post($ownerStore, [
                    'scope' => 'owner', 'start_date' => $period->toDateString(), 'end_date' => $period->endOfMonth()->toDateString(),
                ])->assertRedirect();
            }
            $this->post($store, ['yearly_start_date' => '2025-01-01', 'yearly_end_date' => '2025-12-31'])->assertRedirect();
            $annual = DB::table('power_saved_reports')->where('title', '2025 Annual Electricity Report')->first();
            $this->assertNotNull($annual);
            $this->get(route('admin.utility-stats.yearly.show', $annual->id))->assertOk()
                ->assertSeeInOrder(['December 2025', '₦81,000,300.25', '₦200,123,400.50', '₦75,000,400.25', '₦5,000,500.75', '₦280,124,301.50', '-₦199,124,001.25', 'Annual total']);
            if ($directory = getenv('AVM_TEST_PDF_DIR')) {
                file_put_contents($directory.'/annual-electricity-large.pdf', Storage::disk('local')->get($annual->file_path));
            }
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_fresh_monthly_reports_only_include_unreported_entries_and_keep_the_full_history(): void
    {
        $this->prepareElectricityReport(false);
        $range = ['start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'scope' => 'owner'];
        $legacyId = DB::table('power_saved_reports')->insertGetId($range + [
            'title' => 'Legacy monthly report', 'file_path' => 'legacy.pdf', 'created_at' => '2026-12-13 18:00:00',
        ]);
        Storage::disk('local')->put('legacy.pdf', '%PDF-fixture');
        $old = ['bill_date' => '2026-12-12', 'created_at' => '2026-12-12 08:00:00'];
        DB::table('power_estimated_utility_bills')->insert($old + ['description' => 'Reported estimate', 'amount' => 900, 'unit' => 'AFLOOR1']);
        DB::table('power_utility_bills')->insert($old + ['description' => 'Reported EKEDC', 'amount' => 300]);
        DB::table('power_diesel_purchases')->insert([
            'purchase_date' => '2026-12-12', 'total_cost' => 100, 'created_at' => $old['created_at'], 'receipt_path' => 'diesel/original.pdf',
            'receipt_name' => 'original.pdf',
        ]);
        Storage::disk('local')->put('diesel/original.pdf', '%PDF-fixture');
        DB::table('power_miscellaneous_expenses')->insert([
            'expense_date' => '2026-12-12', 'amount' => 80, 'description' => 'Reported repair', 'created_at' => $old['created_at'],
        ]);
        DB::table('power_estimated_utility_bills')->insert([
            'bill_date' => '2026-12-12', 'amount' => 200, 'description' => 'Unreported adjustment',
            'unit' => 'AFLOOR1', 'created_at' => '2026-12-14 08:00:00',
        ]);
        DB::table('power_transactions')->insert(['source_key' => 'december', 'token_date' => '2026-12-12 00:00:00', 'amount' => 150]);
        $migration = require database_path('migrations/2026_12_15_000001_track_saved_monthly_power_report_entries.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('power_report_entries', 4);

        $draft = route('admin.utility-stats.create', $range);
        $this->get($draft)->assertOk()->assertSee('Unreported adjustment')->assertDontSee('Reported estimate')
            ->assertDontSee('Reported EKEDC')->assertDontSee('Reported repair')->assertDontSee('original.pdf');
        $this->get(route('admin.utility-stats.statistics', $range))->assertOk()
            ->assertSee('Unreported adjustment')->assertSee('Reported estimate')->assertSee('Reported EKEDC')
            ->assertSee('Reported repair')->assertSee('original.pdf');

        $this->postJson(route('admin.utility-stats.estimated-electricity-bill'), [
            'bill_date' => '2026-12-14', 'description' => 'New estimate', 'amount' => 50, 'unit' => 'AFLOOR1',
            'report_start_date' => $range['start_date'], 'report_end_date' => $range['end_date'], 'report_draft' => 1,
        ])->assertCreated()->assertJsonPath('totals.estimated', 250)->assertJsonPath('totals.expenditure', 0);

        $preview = route('admin.utility-stats.reports.preview', $range);
        $legacyDownload = route('admin.utility-stats.reports.download', $legacyId);
        $this->get($preview)->assertStatus(409)->assertJsonPath('download_url', $legacyDownload);
        $this->get($legacyDownload)->assertOk();
        $this->delete(route('admin.utility-stats.reports.delete', $legacyId))->assertRedirect();

        $rendered = [];
        \Illuminate\Support\Facades\View::composer('admin.power-stats.pdf', function ($view) use (&$rendered) {
            $rendered[] = $view->getData();
        });
        $this->get($preview)->assertOk();
        $this->get($draft)->assertSee('New estimate');
        $this->assertDatabaseCount('power_report_entries', 4);
        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect(route('admin.utility-stats.index'));
        $savedId = DB::table('power_saved_reports')->max('id');
        $this->assertDatabaseCount('power_report_entries', 6);
        $this->get($draft)->assertOk()->assertDontSee('New estimate')->assertDontSee('Unreported adjustment');
        $this->get($preview)->assertStatus(409);
        foreach ([$rendered[0], $rendered[1]] as $draftData) {
            $this->assertEqualsCanonicalizing(['Unreported adjustment', 'New estimate'],
                $draftData['estimatedBillRows']->pluck('description')->all());
            $this->assertCount(1, $draftData['rows']);
            $this->assertTrue($draftData['billRows']->isEmpty() && $draftData['dieselRows']->isEmpty() && $draftData['miscRows']->isEmpty());
        }
        $this->assertCount(2, $rendered);
        $this->get(route('admin.utility-stats.reports.download', $savedId))->assertOk();
        $this->delete(route('admin.utility-stats.reports.delete', $savedId))->assertRedirect();
        $this->assertDatabaseCount('power_report_entries', 6);
        $this->assertSame(6, DB::table('power_report_entries')->whereNull('report_id')->count());
        $this->get($draft)->assertDontSee('New estimate');
        Storage::disk('local')->assertExists('diesel/original.pdf');
        $year = \App\Support\UtilityStats::yearlySummary(CarbonImmutable::parse('2026-12-31'));
        $this->assertSame([], $year['months']);
        $this->assertSame(0.0, $year['totals']['revenue']);
        $this->assertSame(0.0, $year['totals']['expenses']);
    }

    public function test_apartment_monthly_drafts_exclude_their_saved_entries_without_hiding_them_from_the_owner(): void
    {
        $this->prepareElectricityReport();
        $range = ['scope' => 'apartment', 'unit' => 'AFLOOR1', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        DB::table('power_estimated_utility_bills')->insert([
            'bill_date' => '2026-12-12', 'amount' => 500, 'description' => 'Apartment meter estimate', 'unit' => 'AFLOOR1',
        ]);
        $expense = ['expense_date' => '2026-12-12', 'description' => 'Reported apartment repair', 'amount' => 100];
        DB::table('apartment_miscellaneous_expenses')->insert($expense + ['apartment_key' => 'AFLOOR1']);
        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect();
        $this->get(route('admin.utility-stats.create', $range))->assertOk()
            ->assertDontSee('Reported apartment repair')->assertViewHas('estimatedElectricityBill', 0);
        $this->get(route('admin.utility-stats.create', array_replace($range, ['scope' => 'owner'])))
            ->assertOk()->assertSee('Apartment meter estimate');
        $this->postJson(route('admin.apartment-report-expenses.store'), $range + [
            'report_context' => 'utility_monthly',
            'items' => [array_replace($expense, ['description' => 'New apartment repair', 'amount' => 25])],
        ])->assertCreated()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.description', 'New apartment repair')->assertJsonPath('total', 25);
        $this->assertDatabaseCount('apartment_miscellaneous_expenses', 2);
        $report = DB::table('power_saved_reports')->first();
        $edit = route('admin.utility-stats.reports.edit', $report->id);
        $update = route('admin.utility-stats.reports.update', $report->id);
        $this->get($edit)->assertOk()->assertSee('Reported apartment repair')->assertSee('New apartment repair')
            ->assertSee('Apartment meter estimate');
        $this->patch($update, ['version' => hash('sha256', $report->file_path)])->assertRedirect($edit);
        $this->assertDatabaseCount('power_saved_reports', 1);
        $this->assertDatabaseCount('power_report_entries', 3);
        $this->get(route('admin.utility-stats.create', $range))->assertDontSee('New apartment repair');
    }

    public function test_monthly_reports_reject_duplicates_even_when_the_dates_or_month_picker_are_changed(): void
    {
        $this->prepareElectricityReport();
        $store = route('admin.utility-stats.reports.store');
        $range = ['scope' => 'owner', 'start_date' => '2026-12-01', 'end_date' => '2026-12-05'];
        $this->post($store, $range)->assertRedirect(route('admin.utility-stats.index'));
        $existing = DB::table('power_saved_reports')->first();
        $duplicate = array_replace($range, ['month' => '2027-01', 'start_date' => '2026-12-20', 'end_date' => '2027-01-03']);

        $this->get(route('admin.utility-stats.reports.preview', $duplicate))->assertStatus(409)
            ->assertJsonPath('message', 'A report already exists for December 2026 for this selection.')
            ->assertJsonPath('download_url', route('admin.utility-stats.reports.download', $existing->id));
        $this->postJson($store, $duplicate)->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->assertDatabaseCount('power_saved_reports', 1);
        $this->assertSame([$existing->file_path], Storage::disk('local')->allFiles('utility-stats/generated'));

        $this->post($store, array_replace($range, ['start_date' => '2027-01-01', 'end_date' => '2027-01-31']))->assertRedirect();
        $this->post($store, array_replace($range, ['scope' => 'all_apartments']))->assertRedirect();
        $apartment = array_replace($range, ['scope' => 'apartment', 'unit' => 'C2FLOOOR1']);
        $this->post($store, $apartment)->assertRedirect();
        $this->postJson($store, array_replace($apartment, ['unit' => 'C2FLOOR1']))->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->post($store, array_replace($apartment, ['unit' => 'AFLOOR1']))->assertRedirect();
        $this->assertDatabaseCount('power_saved_reports', 5);
    }

    public function test_monthly_report_rechecks_for_duplicates_before_committing_the_pdf(): void
    {
        $this->prepareElectricityReport();
        $range = ['scope' => 'owner', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        \Illuminate\Support\Facades\View::composer('admin.power-stats.pdf', function () use ($range) {
            DB::table('power_saved_reports')->insert($range + [
                'title' => 'Another saved report', 'file_path' => 'first.pdf',
            ]);
        });

        $this->postJson(route('admin.utility-stats.reports.store'), $range)
            ->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->assertDatabaseCount('power_saved_reports', 1);
        $this->assertDatabaseHas('power_saved_reports', ['file_path' => 'first.pdf']);
        $this->assertSame([], Storage::disk('local')->allFiles('utility-stats/generated'));
    }

    public function test_editing_an_owner_report_regenerates_the_same_pdf_record_with_all_its_entries(): void
    {
        $this->prepareElectricityReport();
        $range = ['scope' => 'owner', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        DB::table('power_transactions')->insert(['source_key' => 'edit-meter', 'token_date' => '2026-12-13 10:00:00', 'amount' => 900, 'payment_ref' => 'METER-FOR-EDIT']);
        DB::table('power_utility_bills')->insert(['bill_date' => '2026-12-01', 'amount' => 400, 'description' => 'Original EKEDC entry']);
        DB::table('power_estimated_utility_bills')->insert([
            'bill_date' => '2026-12-10', 'amount' => 320, 'description' => 'Original estimate', 'unit' => 'AFLOOR1',
        ]);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGZkAAAAASUVORK5CYII=');
        $receipt = fn ($name) => UploadedFile::fake()->createWithContent($name, $png);
        $this->post(route('admin.utility-stats.diesel'), [
            'purchase_date' => '2026-12-06', 'total_cost' => 450, 'notes' => 'Original diesel note',
            'receipts' => [$receipt('original-diesel.png')],
        ])->assertRedirect();
        $dieselId = DB::table('power_diesel_purchases')->value('id');
        $otherId = DB::table('power_diesel_purchases')->insertGetId(['purchase_date' => '2026-11-15', 'total_cost' => 200, 'supplier' => 'November expense']);

        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect();
        $report = DB::table('power_saved_reports')->first();
        $edit = route('admin.utility-stats.reports.edit', $report->id);
        $update = route('admin.utility-stats.reports.update', $report->id);
        $version = hash('sha256', $report->file_path);
        $oldReceipt = DB::table('power_diesel_purchases')->find($dieselId)->receipt_path;
        DB::table('power_miscellaneous_expenses')->insert([
            'expense_date' => '2026-12-10', 'amount' => 60, 'category' => 'other', 'description' => 'Late maintenance expense',
        ]);
        $this->get(route('admin.utility-stats.index'))->assertSee($edit, false);
        $this->get($edit)->assertOk()->assertSee('Original EKEDC entry')->assertSee('Original estimate')
            ->assertSee('Original diesel note')->assertSee('original-diesel.png')->assertSee('Late maintenance expense')
            ->assertSee('METER-FOR-EDIT')->assertDontSee('November expense');
        $this->get(route('admin.utility-stats.create', $range))->assertDontSee('Original EKEDC entry');

        $editEntry = ['version' => $version, 'kind' => 'diesel', 'entry_id' => $dieselId, 'purchase_date' => '2026-12-06', 'total_cost' => 500, 'notes' => 'Corrected diesel note'];
        $this->patchJson($update, array_replace($editEntry, ['entry_id' => $otherId]))
            ->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->patchJson($update, array_replace($editEntry, ['purchase_date' => '2027-01-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('purchase_date');

        $rendered = null;
        \Illuminate\Support\Facades\View::composer('admin.power-stats.pdf', function ($view) use (&$rendered) {
            $rendered = $view->getData();
        });
        $this->from($edit)->post($update, $editEntry + [
            '_method' => 'PATCH', 'receipts' => [$receipt('diesel-page-two.png'), $receipt('diesel-page-three.png')],
        ])->assertRedirect($edit);
        $updated = DB::table('power_saved_reports')->find($report->id);
        $this->assertDatabaseCount('power_saved_reports', 1);
        $this->assertDatabaseCount('power_report_entries', 4);
        $this->assertEquals(500, $updated->diesel_total);
        $this->assertEquals(60, $updated->misc_total);
        $this->assertEquals(400, $updated->bill_total);
        $this->assertEquals(900, $updated->electricity_vended);
        $this->assertSame($report->created_at, $updated->created_at);
        $this->assertNotSame($report->file_path, $updated->file_path);
        Storage::disk('local')->assertMissing($report->file_path);
        Storage::disk('local')->assertExists([$updated->file_path, $oldReceipt]);
        $html = view('admin.power-stats.pdf', $rendered)->render();
        foreach (['original-diesel.png', 'diesel-page-two.png', 'diesel-page-three.png', 'Corrected diesel note',
            'Late maintenance expense', 'Original EKEDC entry', 'Original estimate', 'METER-FOR-EDIT'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->get(route('admin.utility-stats.reports.download', $report->id))->assertOk();
        if ($directory = getenv('AVM_TEST_PDF_DIR')) {
            file_put_contents($directory.'/edited-monthly-report.pdf', Storage::disk('local')->get($updated->file_path));
        }
        $this->patchJson($update, $editEntry)->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->postJson(route('admin.utility-stats.reports.store'), $range)->assertUnprocessable()->assertJsonValidationErrors('report');
    }

    public function test_a_failed_report_regeneration_rolls_back_the_correction_and_preserves_the_pdf(): void
    {
        $this->prepareElectricityReport();
        $range = ['scope' => 'owner', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        $entry = DB::table('power_diesel_purchases')->insertGetId(['purchase_date' => '2026-12-06', 'total_cost' => 450]);
        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect();
        $report = DB::table('power_saved_reports')->first();
        $original = Storage::disk('local')->get($report->file_path);
        \Illuminate\Support\Facades\View::composer('admin.power-stats.pdf', function () {
            throw new RuntimeException('PDF generation failed in fixture.');
        });

        $this->post(route('admin.utility-stats.reports.update', $report->id), [
            '_method' => 'PATCH',
            'version' => hash('sha256', $report->file_path), 'kind' => 'diesel',
            'entry_id' => $entry, 'purchase_date' => '2026-12-06', 'total_cost' => 500,
            'receipts' => [UploadedFile::fake()->image('rollback.png')],
        ])->assertStatus(500);
        $this->assertDatabaseHas('power_diesel_purchases', ['id' => $entry, 'total_cost' => 450]);
        $this->assertDatabaseHas('power_saved_reports', ['id' => $report->id, 'file_path' => $report->file_path, 'diesel_total' => 450]);
        $this->assertSame($original, Storage::disk('local')->get($report->file_path));
        $this->assertSame([$report->file_path], Storage::disk('local')->allFiles('utility-stats/generated'));
        $this->assertSame([], Storage::disk('local')->allFiles('utility-stats/expense-receipts'));
    }

    public function test_stats_receipts_accept_20_mb_on_create_and_edit_and_reject_larger_uploads(): void
    {
        $this->prepareElectricityReport();
        $range = ['scope' => 'owner', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
        $period = ['report_start_date' => $range['start_date'], 'report_end_date' => $range['end_date']];
        $file = fn (string $name, int $size) => UploadedFile::fake()
            ->createWithContent($name.'.pdf', "%PDF-1.4\n%%EOF\n")->size($size);
        $purchase = $period + ['purchase_date' => '2026-12-06', 'total_cost' => 450];
        $upload = route('admin.utility-stats.diesel');

        $this->get(route('admin.utility-stats.create', $range))->assertOk()
            ->assertSee('data-max-upload-mb="20"', false)->assertSee('20 MB per upload.');
        $this->post($upload, $purchase + ['receipts' => [$file('part-one', 12 * 1024), $file('part-two', 8 * 1024 + 1)]],
            ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('receipts');
        $this->post($upload, $purchase + ['receipt' => $file('legacy-over-limit', 20 * 1024 + 1)],
            ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('receipt');
        $this->assertDatabaseCount('power_diesel_purchases', 0);
        $this->assertSame([], Storage::disk('local')->files('utility-stats/expense-receipts'));
        $saved = $this->post($upload, $purchase + ['receipt' => $file('legacy-20mb', 20 * 1024)],
            ['Accept' => 'application/json'])->assertCreated();
        $entry = $saved->json('purchase.id');
        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect();
        $report = DB::table('power_saved_reports')->first();
        $edit = route('admin.utility-stats.reports.edit', $report->id);
        $update = route('admin.utility-stats.reports.update', $report->id);
        $correction = $purchase + [
            '_method' => 'PATCH', 'version' => hash('sha256', $report->file_path), 'kind' => 'diesel', 'entry_id' => $entry,
        ];

        $this->get($edit)->assertOk()->assertSee('data-max-upload-mb="20"', false)->assertSee('20 MB per upload.');
        $this->post($update, $correction + ['receipts' => [$file('too-large', 20 * 1024 + 1)]],
            ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('receipts.0');
        $this->post($update, $correction + ['receipts' => [$file('edit-page-one', 12 * 1024), $file('edit-page-two', 8 * 1024)]])
            ->assertRedirect($edit);
        $this->get($edit)->assertSee('legacy-20mb.pdf')->assertSee('edit-page-one.pdf')->assertSee('edit-page-two.pdf');
        $this->assertCount(3, Storage::disk('local')->files('utility-stats/expense-receipts'));
    }

    public function test_owner_report_lists_apartments_without_vending_or_estimated_billing_for_each_month(): void
    {
        $this->prepareElectricityReport();
        DB::table('power_transactions')->insert([
            ['source_key' => 'before-report', 'token_date' => '2025-12-14 23:59:59', 'account' => 'AFLOOR3', 'external_label' => null, 'amount' => 100],
            ['source_key' => 'mars-december', 'token_date' => '2025-12-15 00:00:00', 'account' => null, 'external_label' => ' afloor1 ', 'amount' => 100],
            ['source_key' => 'boutique-december', 'token_date' => '2025-12-16 09:00:00', 'account' => 'BOUTIQUE', 'external_label' => null, 'amount' => 100],
            ['source_key' => 'maison-january', 'token_date' => '2026-01-10 23:59:59', 'account' => 'C2FLOOOR1', 'external_label' => null, 'amount' => 100],
            ['source_key' => 'after-report', 'token_date' => '2026-01-11 00:00:00', 'account' => 'AFLOOR1', 'external_label' => null, 'amount' => 100],
        ]);
        DB::table('power_estimated_utility_bills')->insert([
            ['bill_date' => '2025-12-18', 'amount' => 100, 'unit' => 'AFLOOR3'],
            ['bill_date' => '2025-12-18', 'amount' => 100, 'unit' => 'RESTAURANT'],
            ['bill_date' => '2026-01-09', 'amount' => 100, 'unit' => null],
            ['bill_date' => '2026-01-11', 'amount' => 100, 'unit' => 'BFLOOR5'],
        ]);
        $rendered = [];
        \Illuminate\Support\Facades\View::composer('admin.power-stats.pdf', function ($view) use (&$rendered) {
            $rendered[] = $view->getData()['monthsWithoutVending'];
        });
        $period = ['start_date' => '2025-12-15', 'end_date' => '2026-01-10'];
        $owner = $period + ['scope' => 'owner'];
        $this->get(route('admin.utility-stats.reports.preview', $owner))->assertOk();
        $this->post(route('admin.utility-stats.reports.store'), $owner)->assertRedirect();
        $report = DB::table('power_saved_reports')->first();
        $this->patch(route('admin.utility-stats.reports.update', $report->id), ['version' => hash('sha256', $report->file_path)])
            ->assertRedirect();
        $this->get(route('admin.utility-stats.pdf', $period + ['scope' => 'apartment', 'unit' => 'AFLOOR1']))->assertOk();

        $this->assertSame($rendered[0], $rendered[1]);
        $this->assertSame($rendered[0], $rendered[2]);
        $this->assertSame([], $rendered[3]);
        [$december, $january] = $rendered[0];
        $this->assertSame(['2025-12-15', '2025-12-31'], [$december['start'], $december['end']]);
        $this->assertSame(['2026-01-01', '2026-01-10'], [$january['start'], $january['end']]);
        $apartments = \App\Support\UtilityStats::UNITS;
        $this->assertSame(array_diff_key($apartments, ['AFLOOR1' => true, 'AFLOOR3' => true]), $december['apartments']);
        $this->assertSame(array_diff_key($apartments, ['C2FLOOR1' => true]), $january['apartments']);
        $html = view('admin.power-stats.pdf-apartments-without-vending', ['monthsWithoutVending' => $rendered[0]])->render();
        $this->assertStringContainsString('Apartments that did not vend electricity', $html);
        $this->assertStringContainsString('20 apartments with no vending or estimated billing', $html);
        $this->assertStringContainsString('21 apartments with no vending or estimated billing', $html);
        $this->assertStringNotContainsString('BOUTIQUE', $html);
        $report = DB::table('power_saved_reports')->find($report->id);
        $this->assertEquals(300, $report->estimated_billing_total);
        if ($directory = getenv('AVM_TEST_PDF_DIR')) {
            file_put_contents($directory.'/owner-apartments-without-vending.pdf', Storage::disk('local')->get($report->file_path));
        }
    }

    public function test_utility_reports_append_every_page_from_uploaded_pdf_receipts(): void
    {
        $finder = new \Symfony\Component\Process\ExecutableFinder();
        $text = $finder->find('pdftotext');
        if (!$finder->find('pdfinfo') || !$finder->find('pdfunite') || !$text) {
            $this->markTestSkipped('Poppler is needed to verify receipt pages in the PDF.');
        }
        $this->prepareElectricityReport();
        $range = ['scope' => 'owner', 'start_date' => '2026-04-01', 'end_date' => '2026-04-30'];
        $attachment = app('dompdf.wrapper')->loadHTML(
            '<div>AVM DIESEL RECEIPT FIRST PAGE</div><div style="page-break-before:always">AVM DIESEL RECEIPT SECOND PAGE</div>'
        )->output();
        $this->post(route('admin.utility-stats.diesel'), [
            'purchase_date' => '2026-04-06', 'total_cost' => 450,
            'receipts' => [
                UploadedFile::fake()->createWithContent('invoice.pdf', $attachment),
                UploadedFile::fake()->createWithContent('unreadable.pdf', "%PDF-1.4\n%%EOF\n"),
            ],
        ])->assertRedirect();
        $entry = DB::table('power_diesel_purchases')->first();
        $url = route('admin.utility-stats.receipt', ['id' => $entry->id, 'preview' => 1]);
        $this->get(route('admin.utility-stats.create', $range))->assertOk()->assertSee($url, false)
            ->assertSee('aria-label="Download invoice.pdf"', false);
        $preview = $this->get(route('admin.utility-stats.reports.preview', $range))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('admin.utility-stats.reports.store'), $range)->assertRedirect();
        $report = DB::table('power_saved_reports')->first();
        $update = route('admin.utility-stats.reports.update', $report->id);
        $this->patch($update, ['version' => hash('sha256', $report->file_path)])->assertRedirect();
        $updated = DB::table('power_saved_reports')->find($report->id);
        $this->get(route('admin.utility-stats.reports.download', $report->id))->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'avm-pdf-test-');
        try {
            foreach ([$preview->getContent(), Storage::disk('local')->get($updated->file_path)] as $pdf) {
                file_put_contents($file, $pdf);
                $pages = explode("\f", (new \Symfony\Component\Process\Process([$text, $file, '-']))->mustRun()->getOutput());
                $summary = implode("\n", array_slice($pages, 0, -3));
                $this->assertStringContainsString('Appended to this report', $summary);
                $this->assertStringContainsString('Open original PDF', $summary);
                $this->assertStringContainsString('AVM DIESEL RECEIPT FIRST PAGE', $pages[count($pages) - 3]);
                $this->assertStringContainsString('AVM DIESEL RECEIPT SECOND PAGE', $pages[count($pages) - 2]);
            }
        } finally {
            unlink($file);
        }
    }

    private function prepareElectricityReport(bool $trackReportEntries = true): void
    {
        require_once database_path('migrations/2026_12_02_000001_create_power_stats_tables.php');
        require_once database_path('migrations/2026_12_02_120000_extend_utility_stats_tables.php');
        (new \CreatePowerStatsTables)->up();
        (new \ExtendUtilityStatsTables)->up();
        (require database_path('migrations/2026_12_02_170000_add_utility_owner_summary_fields.php'))->up();
        (require database_path('migrations/2026_12_13_130000_add_utility_expense_receipts.php'))->up();
        (require database_path('migrations/2026_12_13_140000_create_power_estimated_utility_bills.php'))->up();
        (require database_path('migrations/2026_12_13_163600_add_unit_to_power_estimated_utility_bills.php'))->up();
        (require database_path('migrations/2026_12_15_000002_create_power_monthly_report_locks_table.php'))->up();
        if ($trackReportEntries) {
            (require database_path('migrations/2026_12_15_000001_track_saved_monthly_power_report_entries.php'))->up();
        }
        $user = new User(['name' => 'Reporting admin', 'email' => 'reporting@example.test']);
        $user->id = 1;
        $user->setRelation('users_permission', new \App\Models\UserPermission);
        $this->actingAs($user);
        $_SERVER['REQUEST_URI'] = '/admin/utility-stats/create';
    }

    private function importer(array $pages, array &$history): ServiceChargeImporter
    {
        $stack = HandlerStack::create(new MockHandler(array_map(function ($body) {
            return $body instanceof Response ? $body : new Response(200, [], json_encode($body, JSON_THROW_ON_ERROR));
        }, $pages)));
        $stack->push(Middleware::history($history));
        $portal = Mockery::mock(PowerImporter::class);
        $portal->shouldReceive('authenticatedClient')->once()->andReturn(new Client(['handler' => $stack]));
        return new ServiceChargeImporter($portal);
    }

    private function row(int $id, array $override = []): array
    {
        return array_replace(['transid' => (string) $id, 'acctid' => 'AFLOOR1', 'description' => 'Service Charge',
            'credit' => 0, 'debit' => 0, 'balance' => 0, 'inputedby' => 'Fixture', 'tstamp' => '2026-03-06 12:30:00'], $override);
    }
}
