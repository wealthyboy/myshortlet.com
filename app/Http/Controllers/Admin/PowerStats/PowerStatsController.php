<?php
namespace App\Http\Controllers\Admin\PowerStats;

use App\Http\Controllers\Controller;
use App\Services\PowerStats\PowerImporter;
use App\Support\AdminDate;
use App\Support\ApartmentMiscellaneousExpenses;
use App\Support\ServiceChargeBalance;
use App\Support\UtilityExpenseReceipts;
use App\Support\UtilityReportEntries;
use App\Support\UtilityReportPdf;
use App\Support\UtilityStats;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class PowerStatsController extends Controller
{
    private const EXPENSE_TABLES = [
        'electricity-bill' => 'power_utility_bills',
        'estimated-electricity-bill' => 'power_estimated_utility_bills',
        'diesel' => 'power_diesel_purchases',
        'miscellaneous' => 'power_miscellaneous_expenses',
    ];

    private const EXPENSE_LABELS = [
        'electricity-bill' => 'Electricity bill',
        'estimated-electricity-bill' => 'Estimated electricity bill',
        'diesel' => 'Diesel purchase',
        'miscellaneous' => 'Miscellaneous expense',
    ];

    private const EXPENSE_DATES = [
        'electricity-bill' => 'bill_date',
        'estimated-electricity-bill' => 'bill_date',
        'diesel' => 'purchase_date',
        'miscellaneous' => 'expense_date',
    ];

    private const REPORT_ENTRY_COLLECTIONS = [
        'electricity-bill' => 'billRows',
        'estimated-electricity-bill' => 'estimatedBillRows',
        'diesel' => 'dieselRows',
        'miscellaneous' => 'miscRows',
        'apartment-expense' => 'apartmentExpenses',
    ];

    private const REPORT_PERIOD_RULES = [
        'report_start_date' => 'required|date_format:Y-m-d',
        'report_end_date' => 'required|date_format:Y-m-d|after_or_equal:report_start_date',
    ];

    public function reports(Request $request)
    {
        $filters = $request->validate([
            'scope' => 'nullable|in:owner,all_apartments,apartment,yearly',
            'unit' => 'nullable|string|max:100',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'q' => 'nullable|string|max:100',
        ]);
        // Older reports have entry links but no estimated revenue snapshot.
        $linkedEstimates = UtilityReportEntries::linkedEstimates()
            ->whereColumn('power_report_entries.report_id', 'power_saved_reports.id')
            ->selectRaw('SUM(power_estimated_utility_bills.amount)');
        $query = DB::table('power_saved_reports')->select('power_saved_reports.*')
            ->selectSub($linkedEstimates, 'linked_estimated_billing_total');
        if (!empty($filters['scope'])) $query->where('scope', $filters['scope']);
        if (!empty($filters['unit'])) $query->where('unit', $filters['unit']);
        if (!empty($filters['start_date'])) $query->whereDate('end_date', '>=', $filters['start_date']);
        if (!empty($filters['end_date'])) $query->whereDate('start_date', '<=', $filters['end_date']);
        if (!empty($filters['q'])) {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('title', 'like', '%'.$q.'%')
                    ->orWhere('unit', 'like', '%'.$q.'%');
            });
        }
        $reports = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->appends($request->query());
        // The overview uses live source records, not previously saved PDF totals.
        // Keep the selected month independent of the saved-report search filters.
        $month = $request->input('month', now()->format('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month)) {
            $month = now()->format('Y-m');
        }
        $periodStart = Carbon::createFromFormat('!Y-m-d', $month.'-01');
        $start = $periodStart->toDateString();
        $end = $periodStart->copy()->endOfMonth()->toDateString();
        $monthly = UtilityStats::transactions($start, $end)
            ->selectRaw('COUNT(*) AS transactions, COALESCE(SUM(amount), 0) AS amount')
            ->first();
        $apartmentCount = UtilityStats::vendingByApartment($start, $end)->count();

        $today = CarbonImmutable::today('Africa/Lagos');
        $yearlyStart = $today->startOfYear()->toDateString();
        $yearlyEnd = $today->toDateString();

        return view('admin.power-stats.reports', compact('reports', 'month', 'start', 'end', 'monthly', 'apartmentCount', 'yearlyStart', 'yearlyEnd'));
    }

    public function saveReport(Request $request)
    {
        [$start, $end, $scope, $unit] = $this->reportSelection($request);
        $this->rejectDuplicateMonthlyReport($start, $end, $scope, $unit);
        $data = $this->reportDataForPeriod($start, $end, $scope, $unit, true);
        $title = $scope === 'owner' ? "Owner's Report" : ($scope === 'all_apartments' ? 'All Apartments' : UtilityStats::display($unit));
        $this->storeReport(UtilityReportPdf::render($data), [
            'title' => $title,
            'scope' => $scope,
            'unit' => $scope === 'apartment' ? $unit : null,
            'start_date' => $start,
            'end_date' => $end,
        ] + $this->monthlyTotals($data), $this->reportEntries($data));

        return redirect()->route('admin.utility-stats.index')->with('success', 'Report generated and saved. Download it from the report list.');
    }

    public function editReport(Request $request, int $id)
    {
        $report = $this->monthlyReport($id);
        $this->ensureReportIsEditable($report);

        return $this->reportPage($request, $report);
    }

    public function updateReport(Request $request, int $id)
    {
        $report = $this->monthlyReport($id);
        $this->ensureReportIsEditable($report);
        $version = $request->validate(['version' => 'required|string|size:64'])['version'];
        $path = 'utility-stats/generated/'.Str::uuid().'.pdf';
        $storedReceipts = [];
        $disk = Storage::disk('local');

        try {
            $oldPath = DB::transaction(function () use ($request, $report, $version, $path, $disk, &$storedReceipts) {
                $unit = $report->scope === 'apartment' ? UtilityStats::normalized($report->unit) : null;
                $this->lockMonthlyReports($report->scope, $unit);
                $current = $this->monthlyReport($report->id, true);
                $this->ensureReportIsEditable($current);
                $this->ensureReportVersion($current, $version);
                $period = [$current->start_date, $current->end_date, $current->scope, $unit, true, $current->id];
                $data = $this->reportDataForPeriod(...$period);
                if ($request->has('kind')) {
                    $this->updateReportEntry($request, $data, $storedReceipts);
                    $data = $this->reportDataForPeriod(...$period);
                }

                $linkedEntries = DB::table('power_report_entries')->where('report_id', $current->id)->get()
                    ->mapWithKeys(fn ($entry) => [$entry->kind.':'.$entry->entry_id => true]);
                $pending = array_filter($this->reportEntries($data), fn ($entry) => !isset($linkedEntries[$entry['kind'].':'.$entry['entry_id']]));
                $this->linkReportEntries($current->id, $pending);

                $pdf = UtilityReportPdf::render($data);
                abort_unless($disk->put($path, $pdf), 500, 'Unable to save the utility report.');
                DB::table('power_saved_reports')->where('id', $current->id)->update($this->monthlyTotals($data) + [
                    'file_path' => $path,
                    'updated_at' => now(),
                ]);

                return $current->file_path;
            });
        } catch (\Throwable $error) {
            $disk->delete(array_merge([$path], $storedReceipts));
            throw $error;
        }

        $disk->delete($oldPath);

        $redirect = $request->boolean('from_report_list')
            ? back()
            : redirect()->route('admin.utility-stats.reports.edit', $id);

        return $redirect->with('success', 'Report updated. The regenerated PDF is ready to download.');
    }

    public function approveReport(Request $request, int $id)
    {
        $version = $request->validate(['version' => 'required|string|size:64'])['version'];
        $approver = $request->user()->getAuthIdentifier();
        DB::transaction(function () use ($id, $version, $approver) {
            $report = $this->monthlyReport($id, true);
            if ($report->approved_at) {
                return;
            }

            $this->ensureReportVersion($report, $version);
            if (!Storage::disk('local')->exists($report->file_path)) {
                throw ValidationException::withMessages(['report' => 'Regenerate the missing PDF before approving this report.']);
            }

            // Freeze the estimate amount displayed for reports saved before
            // estimated billing totals were stored with the PDF.
            $estimatedBilling = $report->estimated_billing_total ?? UtilityReportEntries::linkedEstimates()
                ->where('power_report_entries.report_id', $id)->sum('power_estimated_utility_bills.amount');
            DB::table('power_saved_reports')->where('id', $id)->update([
                'estimated_billing_total' => $estimatedBilling,
                'approved_at' => now(),
                'approved_by' => $approver,
            ]);
        }, 3);

        return back()->with('success', 'Report approved and locked.');
    }

    private function ensureReportIsEditable(object $report): void
    {
        abort_if($report->approved_at, 409, 'This report is approved and locked.');
    }

    private function ensureReportVersion(object $report, string $version): void
    {
        if (!hash_equals(hash('sha256', $report->file_path), $version)) {
            throw ValidationException::withMessages(['report' => 'This report was updated. Review the latest PDF and try again.']);
        }
    }

    private function monthlyReport(int $id, bool $lock = false): object
    {
        $query = DB::table('power_saved_reports')->whereIn('scope', ['owner', 'all_apartments', 'apartment']);
        $report = ($lock ? $query->lockForUpdate() : $query)->find($id);
        abort_unless($report, 404);

        return $report;
    }

    private function lockMonthlyReports(string $scope, ?string $unit): void
    {
        DB::table('power_monthly_report_locks')
            ->upsert(['scope' => $scope, 'unit' => $unit ?? ''], ['scope', 'unit'], ['unit']);
    }

    private function monthlyTotals(array $data): array
    {
        $totals = [
            'transaction_count' => $data['rows']->count(),
            'electricity_vended' => $data['rows']->sum('amount'),
            'estimated_billing_total' => $data['estimatedBillRows']->sum('amount'),
            'electricity_cost' => $data['rows']->sum('cost'),
            'diesel_total' => $data['dieselRows']->sum('total_cost'),
            'misc_total' => $data['miscRows']->sum('amount'),
            'bill_total' => $data['billRows']->sum('amount'),
        ];
        if ($data['scope'] === 'owner') {
            $rates = $data['rows']->pluck('tariff');
            $totals['vending_tariff_range'] = json_encode(['min' => $rates->min(), 'max' => $rates->max()], JSON_THROW_ON_ERROR);
        }

        return $totals;
    }

    private function reportEntries(array $data): array
    {
        $entries = [];
        foreach (self::REPORT_ENTRY_COLLECTIONS as $kind => $key) {
            foreach ($data[$key] as $entry) {
                $entries[] = ['scope' => $data['scope'], 'kind' => $kind, 'entry_id' => $entry->id];
            }
        }

        return $entries;
    }

    private function linkReportEntries(int $reportId, array $entries): void
    {
        foreach (array_chunk($entries, 200) as $chunk) {
            $rows = array_map(fn ($entry) => $entry + ['report_id' => $reportId], $chunk);
            if (DB::table('power_report_entries')->insertOrIgnore($rows) !== count($rows)) {
                throw ValidationException::withMessages(['report' => 'Some entries were saved in another report. Reload the report and try again.']);
            }
        }
    }

    private function updateReportEntry(Request $request, array $data, array &$storedReceipts): void
    {
        ['kind' => $kind, 'entry_id' => $entryId] = $request->validate([
            'kind' => ['required', Rule::in(array_keys(self::REPORT_ENTRY_COLLECTIONS))],
            'entry_id' => 'required|integer|min:1',
        ]);
        $eligible = $data[self::REPORT_ENTRY_COLLECTIONS[$kind]]->firstWhere('id', $entryId);
        if (!$eligible) {
            throw ValidationException::withMessages(['report' => 'This entry is outside the selected report.']);
        }

        $dateField = self::EXPENSE_DATES[$kind] ?? 'expense_date';
        $fields = match ($kind) {
            'diesel' => [
                'litres' => 'nullable|numeric|min:0', 'total_cost' => 'required|numeric|min:0',
                'supplier' => 'nullable|string|max:255', 'notes' => 'nullable|string|max:2000',
            ],
            'miscellaneous' => [
                'amount' => 'required|numeric|min:0.01', 'description' => 'required|string|max:255',
                'category' => 'required|in:generator_maintenance,repair_maintenance,other',
            ],
            'apartment-expense' => [
                'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999999999.99', 'regex:/^\d+(?:\.\d{1,2})?$/D'],
                'description' => 'required|string|max:255',
            ],
            default => ['amount' => 'required|numeric|min:0', 'description' => 'nullable|string|max:255'],
        };
        // The estimate's apartment is shared by reports of different scopes.
        // Keep that allocation when correcting the date, amount or description.
        $fields[$dateField] = 'required|date_format:Y-m-d|after_or_equal:'.$data['start'].'|before_or_equal:'.$data['end'];
        $query = $kind === 'apartment-expense' ? DB::table('apartment_miscellaneous_expenses') : $this->expenses($kind);
        if ($kind !== 'apartment-expense') {
            $fields['receipts'] = UtilityExpenseReceipts::LIST_RULE;
            $fields['receipts.*'] = UtilityExpenseReceipts::FILE_RULE;
        }
        $values = $request->validate($fields);
        $entry = (clone $query)->lockForUpdate()->find($entryId);
        abort_unless($entry, 404);
        $uploads = $values['receipts'] ?? [];
        unset($values['receipts']);
        if ($uploads) {
            $values += UtilityExpenseReceipts::store($uploads, $storedReceipts, UtilityExpenseReceipts::forExpense($entry));
        }
        $query->where('id', $entryId)->update($values + ['updated_at' => now()]);
    }

    public function saveYearlyReport(Request $request)
    {
        $today = CarbonImmutable::today('Africa/Lagos');
        $request->mergeIfMissing([
            'yearly_start_date' => $today->startOfYear()->toDateString(),
            'yearly_end_date' => $today->toDateString(),
        ]);
        $dates = $request->validate([
            'yearly_start_date' => 'required|date_format:Y-m-d|before_or_equal:'.$today->toDateString(),
            'yearly_end_date' => 'required|date_format:Y-m-d|after_or_equal:yearly_start_date|before_or_equal:'.$today->toDateString(),
        ], [], [
            'yearly_start_date' => 'start date',
            'yearly_end_date' => 'end date',
        ]);
        $from = CarbonImmutable::parse($dates['yearly_start_date'], 'Africa/Lagos');
        $through = CarbonImmutable::parse($dates['yearly_end_date'], 'Africa/Lagos');
        $summary = UtilityStats::yearlySummary($through, $from);
        if ($summary['months'] === []) {
            throw ValidationException::withMessages([
                'yearly_start_date' => 'No saved Owner’s Reports fall entirely within this date range.',
            ]);
        }
        $sameYear = $from->year === $through->year;
        $startsAtYearBeginning = $summary['start'] === $from->startOfYear()->toDateString();
        [$title, $summary['total_label']] = match (true) {
            !$sameYear => [$from->year.' to '.$through->year.' Electricity Summary', 'Period total'],
            !$startsAtYearBeginning => [$through->year.' Electricity Summary', 'Period total'],
            $summary['end'] === $through->endOfYear()->toDateString() => [$through->year.' Annual Electricity Report', 'Annual total'],
            default => [$through->year.' Year-to-Date Electricity Report Summary', 'Year-to-date total'],
        };
        $pdf = app('dompdf.wrapper')->loadView('admin.power-stats.yearly-pdf', compact('title', 'summary'))
            ->setPaper('a4', 'landscape')->output();
        $totals = $summary['totals'];
        $id = $this->storeReport($pdf, [
            'title' => $title,
            'scope' => 'yearly',
            'start_date' => $summary['start'],
            'end_date' => $summary['end'],
            'transaction_count' => $totals['transactions'],
            'electricity_vended' => $totals['vended'],
            'electricity_cost' => $totals['cost'],
            'diesel_total' => $totals['diesel'],
            'misc_total' => $totals['misc'],
            'bill_total' => $totals['bill'],
            'yearly_summary' => json_encode($summary, JSON_THROW_ON_ERROR),
        ]);

        return redirect()->route('admin.utility-stats.yearly.show', $id);
    }

    public function showYearlyReport($id)
    {
        $report = DB::table('power_saved_reports')->where('scope', 'yearly')->find($id);
        abort_unless($report, 404);
        $summary = json_decode($report->yearly_summary, true, 512, JSON_THROW_ON_ERROR);

        return view('admin.power-stats.yearly', compact('report', 'summary'));
    }

    private function storeReport(string $pdf, array $attributes, array $entries = []): int
    {
        $path = 'utility-stats/generated/'.Str::uuid().'.pdf';
        abort_unless(Storage::disk('local')->put($path, $pdf), 500, 'Unable to save the utility report.');
        try {
            return DB::transaction(function () use ($attributes, $entries, $path) {
                if ($attributes['scope'] !== 'yearly') {
                    ['scope' => $scope, 'unit' => $unit, 'start_date' => $start, 'end_date' => $end] = $attributes;
                    // Serialize saves for this report type and apartment before rechecking for duplicates.
                    $this->lockMonthlyReports($scope, $unit);
                    $this->rejectDuplicateMonthlyReport($start, $end, $scope, $unit);
                }
                $id = DB::table('power_saved_reports')->insertGetId($attributes + [
                    'file_path' => $path,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->linkReportEntries($id, $entries);

                return $id;
            }, 3);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function downloadReport($id)
    {
        $report = DB::table('power_saved_reports')->where('id', $id)->first();
        if (!$report || !Storage::disk('local')->exists($report->file_path)) abort(404);
        $name = 'utility-stats-'.$report->scope.'-'.$report->start_date.'-to-'.$report->end_date.'-'.$report->id.'.pdf';
        return Storage::disk('local')->download($report->file_path, $name);
    }

    public function deleteReport($id)
    {
        $path = DB::transaction(function () use ($id) {
            $report = DB::table('power_saved_reports')->lockForUpdate()->find($id);
            abort_unless($report, 404);
            $this->ensureReportIsEditable($report);
            DB::table('power_saved_reports')->where('id', $id)->delete();

            return $report->file_path;
        });
        Storage::disk('local')->delete($path);

        return redirect()->route('admin.utility-stats.index')
            ->with('success', 'Saved report deleted. Its source records and receipts are still saved.');
    }

    private function scope(Request $request)
    {
        $scope = $request->input('scope', 'owner');
        if (!in_array($scope, ['owner','all_apartments','apartment'], true)) abort(422, 'Invalid report type.');
        $unit = $request->input('unit');
        if ($scope === 'apartment' && !array_key_exists(UtilityStats::normalized($unit), UtilityStats::UNITS)) abort(422, 'Select a valid apartment.');
        return [$scope,$unit];
    }

    public function details(Request $request, string $metric)
    {
        [$month, $start, $end] = UtilityStats::range($request);
        $unit = null;
        $data = [];

        if ($metric === 'vended') {
            $byMeter = UtilityStats::vendingByMeter(UtilityStats::transactions($start, $end));
            $title = 'Total electricity vended';
            $data = compact('byMeter');
        } elseif ($metric === 'apartments') {
            $apartmentsVended = UtilityStats::vendingByApartment($start, $end);
            $apartmentsWithoutVending = array_diff_key(UtilityStats::UNITS, $apartmentsVended->all());
            $commercialVending = UtilityStats::vendingByCommercialUnit($start, $end);
            $title = 'Apartments that vended electricity';
            $data = compact('apartmentsVended', 'apartmentsWithoutVending', 'commercialVending');
        } else {
            $title = 'Electricity transactions';
            $filters = $request->validate(['unit' => 'nullable|string|max:100']);
            $unit = $filters['unit'] ?? null;
            $scope = $unit === null ? 'owner' : 'apartment';
            $base = UtilityStats::transactions($start, $end, $scope, $unit);
            $summary = UtilityStats::vendingTotals($base);
            $transactions = $base->orderByDesc('token_date')->orderByDesc('id')
                ->paginate(40)->appends($request->only(['month', 'start_date', 'end_date', 'unit']));
            $data = compact('transactions', 'summary');
        }

        return view('admin.power-stats.details', $data + compact('metric', 'title', 'month', 'start', 'end', 'unit'));
    }

    public function unitHistory(Request $request, string $unit)
    {
        $unit = UtilityStats::normalized($unit);
        if (!isset(UtilityStats::UNITS[$unit]) && !isset(UtilityStats::COMMERCIAL_UNITS[$unit])) {
            return response()->json(['message' => 'Unknown electricity unit.'], 404);
        }

        $end = $request->validate(['end_date' => 'required|date_format:Y-m-d'])['end_date'];
        $limit = 10;
        $transactions = UtilityStats::recentUnitTransactions($unit, $end, $limit);
        $history = view('admin.power-stats.unit-history', compact('transactions', 'end', 'limit'));

        return response()->json(['html' => $history->render()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request)
    {
        return $this->reportPage($request);
    }

    private function reportPage(Request $request, ?object $editReport = null)
    {
        $reportVersion = null;
        if ($editReport) {
            $start = $editReport->start_date;
            $end = $editReport->end_date;
            $month = substr($start, 0, 7);
            $scope = $editReport->scope;
            $unit = $editReport->unit;
            $reportVersion = hash('sha256', $editReport->file_path);
        } else {
            [$month, $start, $end] = UtilityStats::range($request);
            [$scope, $unit] = $this->scope($request);
        }
        $base = UtilityStats::transactions($start,$end,$scope,$unit);
        $summary = UtilityStats::vendingTotals($base);
        $transactions = (clone $base)->orderBy('token_date','desc')->paginate(40)->appends($request->only(['month','start_date','end_date','scope','unit']));
        $isDraft = $request->routeIs('admin.utility-stats.create');
        $reportId = $editReport->id ?? null;
        $filtered = $isDraft || $editReport !== null;
        $range = [$start, $end];
        $dieselRows = $this->ownerExpenses('diesel', $range, $scope, $filtered, 'desc', $reportId);
        $miscRows = $this->ownerExpenses('miscellaneous', $range, $scope, $filtered, 'desc', $reportId);
        $billRows = $this->ownerExpenses('electricity-bill', $range, $scope, $filtered, 'desc', $reportId);
        $diesel = $dieselRows->sum('total_cost');
        $misc = $miscRows->sum('amount');
        $electricityBill = $billRows->sum('amount');
        $estimatedBillRows = $this->estimatedBills($range, $scope, $unit, $filtered, $reportId)->orderByDesc('bill_date')->get();
        $estimatedElectricityBill = $estimatedBillRows->sum('amount');
        $totalPowerExpenditure = $electricityBill + $diesel + $misc;
        $sync = DB::table('power_sync_runs')->orderByDesc('id')->first();
        $allCount = DB::table('power_transactions')->count();
        $apartmentsVended = $scope === 'all_apartments' ? UtilityStats::vendingByApartment($start, $end) : collect();
        $apartmentExpenses = ApartmentMiscellaneousExpenses::forReport($scope, $unit, $start, $end, $filtered, $reportId);
        return view('admin.power-stats.index',compact('month','start','end','scope','unit','summary','transactions','diesel','misc','dieselRows','miscRows','sync','allCount','electricityBill','billRows','estimatedElectricityBill','estimatedBillRows','totalPowerExpenditure','apartmentExpenses','apartmentsVended','isDraft','editReport','reportVersion'));
    }

    public function importCsv(Request $request, PowerImporter $importer)
    {
        $request->validate(['file'=>'required|file|mimes:csv,txt|max:20480']);
        try { $count=$importer->importCsv($request->file('file')->getRealPath()); return back()->with('success',"Imported or updated {$count} rows."); }
        catch (\Throwable $e) { return back()->withErrors(['import'=>$e->getMessage()]); }
    }

    public function sync(PowerImporter $importer)
    {
        try {
            $importer->import('manual');
            $run=DB::table('power_sync_runs')->orderByDesc('id')->first();
            return back()->with('success','Refresh completed: '.($run->message ?? 'transactions synchronized.'));
        } catch (\Throwable $e) { return back()->withErrors(['sync'=>$e->getMessage()]); }
    }

    public function utilityBill(Request $request)
    {
        $data = $request->validate([
            'bill_date' => 'required|date',
            'amount' => 'required|numeric|min:0',
            'description' => 'nullable|string|max:255',
            'receipts' => UtilityExpenseReceipts::LIST_RULE,
            'receipts.*' => UtilityExpenseReceipts::FILE_RULE,
        ]);
        $period = $request->expectsJson() ? $request->validate(self::REPORT_PERIOD_RULES) : [];
        $data['bill_date'] = Carbon::parse($data['bill_date'])->toDateString();
        [$bill] = $this->saveExpenses('electricity-bill', [$data]);

        if (!$request->expectsJson()) {
            return back()->with('success', 'Electricity bill saved.');
        }

        $inPeriod = $this->inReportPeriod($bill->bill_date, $period);

        return response()->json([
            'message' => $inPeriod ? 'Electricity bill saved.' : 'Electricity bill saved outside the selected report period.',
            'in_period' => $inPeriod,
            'bill' => [
                'id' => $bill->id,
                'bill_date' => $bill->bill_date,
                'amount' => $bill->amount,
                'description' => $bill->description ?? null,
                'display_date' => AdminDate::date($bill->bill_date),
                'delete_url' => route('admin.utility-stats.electricity-bill.delete', $bill->id),
                'receipts' => UtilityExpenseReceipts::links('electricity-bill', $bill),
            ],
            'row_html' => $inPeriod ? $this->expenseRow('electricity-bill', $bill) : null,
            'totals' => $this->expenseTotals($period, $request->boolean('report_draft')),
        ], 201);
    }

    public function estimatedUtilityBill(Request $request)
    {
        $data = $request->validate([
            'bill_date' => 'required|date',
            'amount' => 'required|numeric|min:0',
            'description' => 'nullable|string|max:255',
            'unit' => 'required|string|in:'.implode(',', array_merge(array_keys(UtilityStats::UNITS), array_keys(UtilityStats::COMMERCIAL_UNITS))),
            'receipts' => UtilityExpenseReceipts::LIST_RULE,
            'receipts.*' => UtilityExpenseReceipts::FILE_RULE,
        ]);
        $period = $request->expectsJson() ? $request->validate(self::REPORT_PERIOD_RULES) : [];
        $data['bill_date'] = Carbon::parse($data['bill_date'])->toDateString();
        [$bill] = $this->saveExpenses('estimated-electricity-bill', [$data]);
        if (!$request->expectsJson()) return back()->with('success', 'Estimated electricity bill saved.');
        $inPeriod = $this->inReportPeriod($bill->bill_date, $period);
        return response()->json([
            'message' => $inPeriod ? 'Estimated electricity bill saved.' : 'Estimate saved outside the selected report period.',
            'in_period' => $inPeriod,
            'row_html' => $inPeriod ? $this->expenseRow('estimated-electricity-bill', $bill) : null,
            'totals' => $this->expenseTotals($period, $request->boolean('report_draft')),
        ], 201);
    }

    public function deleteUtilityBill(Request $request, int $id)
    {
        return $this->deleteExpense($request, 'electricity-bill', $id);
    }

    public function diesel(Request $request)
    {
        $data = $request->validate([
            'purchase_date' => 'required|date',
            'litres' => 'nullable|numeric|min:0',
            'total_cost' => 'required|numeric|min:0',
            'supplier' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'receipt' => UtilityExpenseReceipts::OPTIONAL_FILE_RULE,
            'receipts' => UtilityExpenseReceipts::LIST_RULE,
            'receipts.*' => UtilityExpenseReceipts::FILE_RULE,
        ]);
        $period = $request->expectsJson() ? $request->validate([
            'report_start_date' => 'required_with:report_end_date|date_format:Y-m-d',
            'report_end_date' => 'required_with:report_start_date|date_format:Y-m-d|after_or_equal:report_start_date',
        ]) : [];
        if (isset($data['receipt'])) {
            $data['receipts'] = array_merge([$data['receipt']], $data['receipts'] ?? []);
            unset($data['receipt']);
        }
        $data['purchase_date'] = Carbon::parse($data['purchase_date'])->toDateString();
        [$purchase] = $this->saveExpenses('diesel', [$data]);

        if (!$request->expectsJson()) {
            return back()->with('success', 'Diesel purchase saved.');
        }

        $inPeriod = $this->inReportPeriod($purchase->purchase_date, $period);
        $receipts = UtilityExpenseReceipts::links('diesel', $purchase);

        return response()->json([
            'message' => $inPeriod ? 'Diesel purchase saved.' : 'Diesel purchase saved outside the selected report period.',
            'in_period' => $inPeriod,
            'purchase' => [
                'id' => $purchase->id,
                'purchase_date' => $purchase->purchase_date,
                'litres' => $purchase->litres ?? null,
                'display_date' => AdminDate::date($purchase->purchase_date),
                'total_cost' => $purchase->total_cost,
                'supplier' => $purchase->supplier ?? null,
                'receipt_url' => $receipts[0]['url'] ?? null,
                'receipts' => $receipts,
            ],
            'row_html' => $inPeriod ? $this->expenseRow('diesel', $purchase) : null,
            'totals' => $period ? $this->expenseTotals($period, $request->boolean('report_draft')) : null,
        ], 201);
    }

    public function miscellaneous(Request $request)
    {
        $data = $request->validate([
            'expense_date' => 'required|date',
            'items' => 'required|array|min:1|max:100',
            'items.*.description' => 'required|string|max:255',
            'items.*.amount' => 'required|numeric|min:0.01',
            'items.*.category' => 'nullable|in:generator_maintenance,repair_maintenance,other',
            'items.*.receipts' => UtilityExpenseReceipts::LIST_RULE,
            'items.*.receipts.*' => UtilityExpenseReceipts::FILE_RULE,
        ]);
        $date = Carbon::parse($data['expense_date'])->toDateString();
        $entries = [];
        foreach ($data['items'] as $index => $item) {
            $entries[$index] = [
                'expense_date' => $date,
                'description' => $item['description'],
                'amount' => $item['amount'],
                'category' => $item['category'] ?? 'other',
                'receipts' => $item['receipts'] ?? [],
            ];
        }
        $this->saveExpenses('miscellaneous', $entries);

        return back()->with('success', count($entries).' miscellaneous expenses saved.');
    }

    public function attachExpenseReceipts(Request $request, string $kind, int $id)
    {
        $data = $request->validate([
            'receipts' => UtilityExpenseReceipts::REQUIRED_LIST_RULE,
            'receipts.*' => UtilityExpenseReceipts::FILE_RULE,
        ]);
        $stored = [];
        try {
            $expense = DB::transaction(function () use ($data, $kind, $id, &$stored) {
                $expense = $this->expenses($kind)->lockForUpdate()->find($id);
                abort_unless($expense, 404);
                $fields = UtilityExpenseReceipts::store($data['receipts'], $stored, UtilityExpenseReceipts::forExpense($expense));
                $this->expenses($kind)->where('id', $id)->update($fields + ['updated_at' => now()]);

                return (object) ($fields + (array) $expense);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($stored);
            throw $error;
        }

        $message = 'Receipts attached.';
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'receipts_html' => view('admin.power-stats.expense-receipts', [
                    'kind' => $kind,
                    'expense' => $expense,
                    'parameters' => ['kind' => $kind, 'id' => $id],
                    'receipts' => UtilityExpenseReceipts::links($kind, $expense),
                ])->render(),
            ]);
        }

        return back(303, [], route('admin.utility-stats.create', [], false))->with('success', $message);
    }

    public function receipt(Request $request, int $id)
    {
        return $this->expenseReceipt($request, 'diesel', $id);
    }

    public function expenseReceipt(Request $request, string $kind, int $id)
    {
        $index = $request->query('attachment', '0');
        abort_unless(is_string($index) && preg_match('/^[0-9]$/D', $index), 404);
        $expense = $this->expenses($kind)->find($id);
        $file = UtilityExpenseReceipts::forExpense($expense)[(int) $index] ?? null;
        $disk = Storage::disk('local');
        abort_unless($file && $disk->exists($file['path']), 404);

        if ($request->query('preview') === '1') {
            $contentType = $disk->mimeType($file['path']);
            abort_unless(in_array($contentType, ['image/jpeg', 'image/png', 'application/pdf'], true), 404);

            return $disk->response($file['path'], $file['name'], [
                'Content-Type' => $contentType,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return $disk->download($file['path'], $file['name']);
    }

    public function deleteExpense(Request $request, string $kind, int $id)
    {
        $period = $request->expectsJson() ? $request->validate(self::REPORT_PERIOD_RULES) : [];
        $paths = DB::transaction(function () use ($kind, $id) {
            $expense = $this->expenses($kind)->lockForUpdate()->find($id);
            abort_unless($expense, 404);
            $this->expenses($kind)->where('id', $id)->delete();

            return array_column(UtilityExpenseReceipts::forExpense($expense), 'path');
        });
        Storage::disk('local')->delete($paths);

        $message = self::EXPENSE_LABELS[$kind].' deleted.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'totals' => $this->expenseTotals($period, $request->boolean('report_draft'))]);
        }

        return back()->with('success', $message);
    }

    private function expenses(string $kind): Builder
    {
        abort_unless(isset(self::EXPENSE_TABLES[$kind]), 404);

        return DB::table(self::EXPENSE_TABLES[$kind]);
    }

    private function periodExpenses(string $kind, array $range, string $scope, bool $pendingOnly, ?int $reportId = null): Builder
    {
        $query = $this->expenses($kind)->whereBetween(self::EXPENSE_DATES[$kind], $range);

        return $pendingOnly ? UtilityReportEntries::pending($query, $scope, $kind, $reportId) : $query;
    }

    private function ownerExpenses(string $kind, array $range, string $scope, bool $pendingOnly, string $direction = 'asc', ?int $reportId = null): Collection
    {
        return $scope === 'owner'
            ? $this->periodExpenses($kind, $range, $scope, $pendingOnly, $reportId)->orderBy(self::EXPENSE_DATES[$kind], $direction)->get()
            : collect();
    }

    private function estimatedBills(array $range, string $scope, ?string $unit, bool $pendingOnly, ?int $reportId = null): Builder
    {
        $query = $this->periodExpenses('estimated-electricity-bill', $range, $scope, $pendingOnly, $reportId);
        if ($scope === 'apartment') {
            $query->where('unit', UtilityStats::normalized($unit));
        }

        return $query;
    }

    private function saveExpenses(string $kind, array $entries): array
    {
        $stored = [];
        try {
            return DB::transaction(function () use ($kind, $entries, &$stored) {
                $expenses = [];
                foreach ($entries as $index => $entry) {
                    $field = $kind === 'miscellaneous' ? 'items.'.$index.'.receipts' : 'receipts';
                    $receipts = UtilityExpenseReceipts::store($entry['receipts'] ?? [], $stored, [], $field);
                    unset($entry['receipts']);
                    $values = $entry + $receipts;
                    $id = $this->expenses($kind)->insertGetId($values + ['created_at' => now(), 'updated_at' => now()]);
                    $expenses[] = (object) (['id' => $id] + $values);
                }

                return $expenses;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($stored);
            throw $error;
        }
    }

    private function expenseRow(string $kind, object $expense): string
    {
        return view('admin.power-stats.expense-row', compact('kind', 'expense'))->render();
    }

    private function inReportPeriod(string $date, array $period): bool
    {
        return !$period || ($date >= $period['report_start_date'] && $date <= $period['report_end_date']);
    }

    private function expenseTotals(array $period, bool $pendingOnly): array
    {
        $range = [$period['report_start_date'], $period['report_end_date']];
        $bill = (float) $this->periodExpenses('electricity-bill', $range, 'owner', $pendingOnly)->sum('amount');
        $estimate = (float) $this->periodExpenses('estimated-electricity-bill', $range, 'owner', $pendingOnly)->sum('amount');
        $diesel = (float) $this->periodExpenses('diesel', $range, 'owner', $pendingOnly)->sum('total_cost');
        $misc = (float) $this->periodExpenses('miscellaneous', $range, 'owner', $pendingOnly)->sum('amount');

        return ['bill' => $bill, 'estimated' => $estimate, 'diesel' => $diesel, 'misc' => $misc, 'expenditure' => $bill + $diesel + $misc,
            'balance' => (float) UtilityStats::transactions(...$range)->sum('amount') - ($bill + $diesel + $misc)];
    }

    public function meter(Request $request)
    {
        $data=$request->validate(['external_label'=>'required|string|max:255','meter_number'=>'nullable|string|max:255','unit_name'=>'required|string|max:255','unit_type'=>'required|in:apartment,boutique,restaurant']);
        DB::table('power_meters')->updateOrInsert(['external_label'=>$data['external_label']],$data+['updated_at'=>now()]);
        return back()->with('success','Meter mapping saved.');
    }

    public function csv(Request $request)
    {
        list($month,$start,$end)=UtilityStats::range($request);
        list($scope,$unit)=$this->scope($request);
        $filename='utility-stats-'.$scope.'-'.$start.'-to-'.$end.'.csv';
        return response()->streamDownload(function () use ($start,$end,$scope,$unit) {
            $out=fopen('php://output','w');
            fputcsv($out,['Account','Meter No','Apartment/Label','Amount (NGN)','Cost (NGN)','Token Date','Tariff','kWh','Payment Ref','Token','Token Reference','Additional Fields']);
            UtilityStats::transactions($start,$end,$scope,$unit)->orderBy('id')->chunk(300,function ($rows) use ($out) {
                foreach ($rows as $r) fputcsv($out,[$r->account,$r->meter_number,UtilityStats::display($r->external_label ?: $r->account),$r->amount,$r->cost,$r->token_date,$r->tariff,$r->kwh,$r->payment_ref,$r->token,$r->token_reference,$r->raw_fields]);
            });
            if ($scope === 'owner') {
                $bill = DB::table('power_utility_bills')->whereBetween('bill_date',[$start,$end])->sum('amount');
                $dieselTotal = DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->sum('total_cost');
                $miscTotal = DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->sum('amount');
                $vended = UtilityStats::transactions($start,$end,$scope,$unit)->sum('amount');
                fputcsv($out,[]);fputcsv($out,['OWNER SUMMARY','Amount (NGN)']);
                foreach ([['Electricity vended',$vended],['Electricity bill',$bill],['Diesel supplied',$dieselTotal],['Maintenance and miscellaneous',$miscTotal],['Total power expenditure',$bill+$dieselTotal+$miscTotal],['Balance',$vended-$bill-$dieselTotal-$miscTotal]] as $line) fputcsv($out,$line);
                fputcsv($out,[]);fputcsv($out,['ELECTRICITY BILLS']);
                fputcsv($out,['Date','Amount (NGN)','Description']);
                DB::table('power_utility_bills')->whereBetween('bill_date',[$start,$end])->orderBy('bill_date')->chunk(300,function ($rows) use ($out) {
                    foreach ($rows as $r) fputcsv($out,[$r->bill_date,$r->amount,$r->description]);
                });
                fputcsv($out,[]);fputcsv($out,['DIESEL PURCHASES']);
                fputcsv($out,['Date','Litres','Total cost (NGN)','Supplier','Notes','Receipt filename']);
                DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->orderBy('purchase_date')->chunk(300,function ($rows) use ($out) {
                    foreach ($rows as $r) fputcsv($out,[$r->purchase_date,$r->litres,$r->total_cost,$r->supplier,$r->notes,$r->receipt_name]);
                });
                fputcsv($out,[]);fputcsv($out,['MISCELLANEOUS EXPENSES']);
                fputcsv($out,['Date','Description','Amount (NGN)','Category']);
                DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->orderBy('expense_date')->chunk(300,function ($rows) use ($out) {
                    foreach ($rows as $r) fputcsv($out,[$r->expense_date,$r->description,$r->amount,$r->category]);
                });
            }
            fclose($out);
        },$filename,['Content-Type'=>'text/csv']);
    }

    private function apartmentServiceCharge($scope, $unit, $end)
    {
        if ($scope !== 'apartment' || !Schema::hasTable('service_charge_transactions')) return null;

        $totals = ServiceChargeBalance::byApartment($unit, Carbon::parse($end))->first();
        if (!$totals) {
            $totals = (object) ['transaction_count' => 0, 'billed' => 0, 'paid' => 0, 'balance' => 0, 'year_to_date_credits' => 0];
        }
        $totals->net = $totals->balance;
        return $totals;
    }

    public function previewReport(Request $request)
    {
        [$start, $end, $scope, $unit] = $this->reportSelection($request);
        $existing = $this->monthlyReportForPeriod($start, $end, $scope, $unit);
        if ($existing) {
            return response()->json([
                'message' => $this->duplicateMonthlyReportMessage($existing, $start),
                'download_url' => route('admin.utility-stats.reports.download', $existing->id),
            ], 409)->header('Cache-Control', 'private, no-store');
        }

        $pdf = UtilityReportPdf::render($this->reportDataForPeriod($start, $end, $scope, $unit, true));

        return $this->reportPdfResponse($pdf, 'utility-report-preview.pdf', ResponseHeaderBag::DISPOSITION_INLINE);
    }

    public function pdf(Request $request)
    {
        [, $start, $end] = UtilityStats::range($request);
        [$scope, $unit] = $this->scope($request);
        $data = $this->reportDataForPeriod($start, $end, $scope, $unit);

        return $this->reportPdfResponse(
            UtilityReportPdf::render($data), 'utility-stats-'.$scope.'-'.$start.'-'.$end.'.pdf', ResponseHeaderBag::DISPOSITION_ATTACHMENT
        );
    }

    private function reportSelection(Request $request): array
    {
        $request->validate([
            'scope' => 'required|in:owner,all_apartments,apartment',
            'unit' => 'nullable|string|max:100',
            'month' => 'nullable|date_format:Y-m',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
        ]);
        [, $start, $end] = UtilityStats::range($request);
        [$scope, $unit] = $this->scope($request);

        return [$start, $end, $scope, $scope === 'apartment' ? UtilityStats::normalized($unit) : null];
    }

    private function monthlyReportForPeriod(string $start, string $end, string $scope, ?string $unit): ?object
    {
        $query = DB::table('power_saved_reports')->where('scope', $scope)
            ->where('start_date', '<=', CarbonImmutable::parse($end)->endOfMonth()->toDateString())
            ->where('end_date', '>=', CarbonImmutable::parse($start)->startOfMonth()->toDateString());
        if ($scope === 'apartment') {
            $units = $unit === 'C2FLOOR1' ? [$unit, 'C2FLOOOR1'] : [$unit];
            $query->whereIn(DB::raw('UPPER(TRIM(unit))'), $units);
        }

        return $query->orderByDesc('id')->first(['id', 'start_date', 'end_date', 'unit']);
    }

    private function duplicateMonthlyReportMessage(object $existing, string $start): string
    {
        $month = CarbonImmutable::parse(max($existing->start_date, $start))->format('F Y');

        return 'A report already exists for '.$month.' for this selection.';
    }

    private function rejectDuplicateMonthlyReport(string $start, string $end, string $scope, ?string $unit): void
    {
        $existing = $this->monthlyReportForPeriod($start, $end, $scope, $unit);
        if ($existing) {
            throw ValidationException::withMessages(['report' => $this->duplicateMonthlyReportMessage($existing, $start)])
                ->redirectTo(route('admin.utility-stats.index', [
                    'month' => substr(max($existing->start_date, $start), 0, 7),
                    'scope' => $scope,
                    'unit' => $scope === 'apartment' ? $existing->unit : null,
                    'start_date' => $existing->start_date,
                    'end_date' => $existing->end_date,
                ]));
        }
    }

    private function reportDataForPeriod(string $start, string $end, string $scope, ?string $unit, bool $pendingOnly = false, ?int $reportId = null): array
    {
        $rows = UtilityStats::transactions($start, $end, $scope, $unit)->orderBy('external_label')->orderBy('token_date')->get();
        $range = [$start, $end];
        $dieselRows = $this->ownerExpenses('diesel', $range, $scope, $pendingOnly, 'asc', $reportId);
        $miscRows = $this->ownerExpenses('miscellaneous', $range, $scope, $pendingOnly, 'asc', $reportId);
        $billRows = $this->ownerExpenses('electricity-bill', $range, $scope, $pendingOnly, 'asc', $reportId);
        $estimatedBillRows = $this->estimatedBills($range, $scope, $unit, $pendingOnly, $reportId)->orderBy('unit')->orderBy('bill_date')->get();
        $serviceCharge = $this->apartmentServiceCharge($scope, $unit, $end);
        $apartmentExpenses = ApartmentMiscellaneousExpenses::forReport($scope, $unit, $start, $end, $pendingOnly, $reportId);
        $monthsWithoutVending = $scope === 'owner'
            ? UtilityStats::apartmentsWithoutVendingByMonth($rows, $estimatedBillRows, $start, $end)
            : [];

        return compact('start', 'end', 'scope', 'unit', 'rows', 'dieselRows', 'miscRows', 'billRows', 'estimatedBillRows', 'serviceCharge', 'apartmentExpenses', 'monthsWithoutVending');
    }

    private function reportPdfResponse(string $pdf, string $filename, string $disposition)
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $filename),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
