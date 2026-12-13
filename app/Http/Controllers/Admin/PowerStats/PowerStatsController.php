<?php
namespace App\Http\Controllers\Admin\PowerStats;

use App\Http\Controllers\Controller;
use App\Services\PowerStats\PowerImporter;
use App\Support\AdminDate;
use App\Support\ApartmentMiscellaneousExpenses;
use App\Support\ServiceChargeBalance;
use App\Support\UtilityStats;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PowerStatsController extends Controller
{

    public function reports(Request $request)
    {
        $filters = $request->validate([
            'scope' => 'nullable|in:owner,all_apartments,apartment',
            'unit' => 'nullable|string|max:100',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'q' => 'nullable|string|max:100',
        ]);
        $query = DB::table('power_saved_reports');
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

        return view('admin.power-stats.reports', compact('reports', 'month', 'start', 'end', 'monthly', 'apartmentCount'));
    }

    public function saveReport(Request $request)
    {
        $request->validate([
            'scope' => 'required|in:owner,all_apartments,apartment',
            'unit' => 'nullable|string|max:100',
            'month' => 'nullable|date_format:Y-m',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);
        list($month, $start, $end) = UtilityStats::range($request);
        list($scope, $unit) = $this->scope($request);
        $rows = UtilityStats::transactions($start,$end,$scope,$unit)->orderBy('external_label')->orderBy('token_date')->get();
        $dieselRows = $scope === 'owner' ? DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->orderBy('purchase_date')->get() : collect();
        $miscRows = $scope === 'owner' ? DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->orderBy('expense_date')->get() : collect();
        $billRows = $scope === 'owner' ? DB::table('power_utility_bills')->whereBetween('bill_date',[$start,$end])->orderBy('bill_date')->get() : collect();

        $serviceCharge = $this->apartmentServiceCharge($scope, $unit, $end);
        $apartmentExpenses = ApartmentMiscellaneousExpenses::forReport($scope, $unit, $start, $end);
        $pdf = app('dompdf.wrapper')->loadView('admin.power-stats.pdf', compact('start','end','scope','unit','rows','dieselRows','miscRows','billRows','serviceCharge','apartmentExpenses'))->setPaper('a4','landscape')->output();
        $path = 'utility-stats/generated/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $pdf);
        $title = $scope === 'owner' ? "Owner's Report" : ($scope === 'all_apartments' ? 'All Apartments' : UtilityStats::display($unit));
        try {
            DB::table('power_saved_reports')->insert([
                'title' => $title,
                'scope' => $scope,
                'unit' => $scope === 'apartment' ? $unit : null,
                'start_date' => $start,
                'end_date' => $end,
                'transaction_count' => $rows->count(),
                'electricity_vended' => $rows->sum('amount'),
                'electricity_cost' => $rows->sum('cost'),
                'diesel_total' => $dieselRows->sum('total_cost'),
                'misc_total' => $miscRows->sum('amount'),
                'bill_total' => $billRows->sum('amount'),
                'file_path' => $path,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        return redirect()->route('admin.utility-stats.index')->with('success', 'Report generated and saved. Download it from the report list.');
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
        [$paths, $dieselCount, $miscCount] = DB::transaction(function () use ($id) {
            $report = DB::table('power_saved_reports')->lockForUpdate()->find($id);
            abort_unless($report, 404);
            $paths = [$report->file_path];
            $dieselCount = 0;
            $miscCount = 0;
            if ($report->scope === 'owner') {
                $range = [$report->start_date, $report->end_date];
                DB::table('power_diesel_purchases')->whereBetween('purchase_date', $range)
                    ->lockForUpdate()->chunkById(200, function ($purchases) use (&$paths, &$dieselCount) {
                        foreach ($purchases as $purchase) {
                            if ($purchase->receipt_path) $paths[] = $purchase->receipt_path;
                            // Deployments with multiple attachments store the additional paths separately.
                            foreach (json_decode($purchase->receipt_attachments ?? '[]', true) ?? [] as $receipt) {
                                if (!empty($receipt['path'])) $paths[] = $receipt['path'];
                            }
                        }
                        $dieselCount += DB::table('power_diesel_purchases')->whereIn('id', $purchases->pluck('id'))->delete();
                    });
                $miscCount = DB::table('power_miscellaneous_expenses')->whereBetween('expense_date', $range)->delete();
            } elseif ($report->scope === 'apartment') {
                $miscCount = ApartmentMiscellaneousExpenses::deleteForReport($report);
            }
            DB::table('power_saved_reports')->where('id', $id)->delete();
            return [array_values(array_unique($paths)), $dieselCount, $miscCount];
        });
        Storage::disk('local')->delete($paths);
        return redirect()->route('admin.utility-stats.index')
            ->with('success', "Saved report deleted. Diesel purchases removed: {$dieselCount}. Miscellaneous expenses removed: {$miscCount}.");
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
        list($month,$start,$end) = UtilityStats::range($request);
        list($scope,$unit) = $this->scope($request);
        $base = UtilityStats::transactions($start,$end,$scope,$unit);
        $summary = UtilityStats::vendingTotals($base);
        $byMeter = UtilityStats::vendingByMeter(clone $base);
        $transactions = (clone $base)->orderBy('token_date','desc')->paginate(40)->appends($request->only(['month','start_date','end_date','scope','unit']));
        $diesel = $scope === 'owner' ? DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->sum('total_cost') : 0;
        $misc = $scope === 'owner' ? DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->sum('amount') : 0;
        $dieselRows = $scope === 'owner' ? DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->orderBy('purchase_date','desc')->get() : collect();
        foreach ($dieselRows as $purchase) $purchase->receipts = $this->dieselReceiptLinks($purchase);
        $miscRows = $scope === 'owner' ? DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->orderBy('expense_date','desc')->get() : collect();
        $electricityBill = $scope === 'owner' ? DB::table('power_utility_bills')->whereBetween('bill_date',[$start,$end])->sum('amount') : 0;
        $billRows = $scope === 'owner' ? DB::table('power_utility_bills')->whereBetween('bill_date',[$start,$end])->orderBy('bill_date','desc')->get() : collect();
        $repairMaintenance = $scope === 'owner' ? DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->where('category','repair_maintenance')->sum('amount') : 0;
        $generatorMaintenance = $scope === 'owner' ? DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->where('category','generator_maintenance')->sum('amount') : 0;
        $otherMisc = $misc - $repairMaintenance - $generatorMaintenance;
        $totalPowerExpenditure = $electricityBill + $diesel + $misc;
        $powerBalance = $summary->amount - $totalPowerExpenditure;
        $sync = DB::table('power_sync_runs')->orderByDesc('id')->first();
        $meters = DB::table('power_meters')->orderBy('external_label')->get();
        $allCount = DB::table('power_transactions')->count();
        $apartmentsVended = $scope === 'all_apartments' ? UtilityStats::vendingByApartment($start, $end) : collect();
        $apartmentExpenses = ApartmentMiscellaneousExpenses::forReport($scope, $unit, $start, $end);
        return view('admin.power-stats.index',compact('month','start','end','scope','unit','summary','byMeter','transactions','diesel','misc','dieselRows','miscRows','sync','meters','allCount','electricityBill','billRows','repairMaintenance','generatorMaintenance','otherMisc','totalPowerExpenditure','powerBalance','apartmentExpenses','apartmentsVended'));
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
        ]);
        $period = $request->expectsJson() ? $request->validate([
            'report_start_date' => 'required|date_format:Y-m-d',
            'report_end_date' => 'required|date_format:Y-m-d|after_or_equal:report_start_date',
        ]) : [];
        $billId = DB::table('power_utility_bills')->insertGetId($data + ['created_at'=>now(),'updated_at'=>now()]);
        if ($request->expectsJson()) {
            $start = $period['report_start_date'];
            $end = $period['report_end_date'];
            $range = [$start, $end];
            $bill = (float) DB::table('power_utility_bills')->whereBetween('bill_date', $range)->sum('amount');
            $diesel = (float) DB::table('power_diesel_purchases')->whereBetween('purchase_date', $range)->sum('total_cost');
            $misc = (float) DB::table('power_miscellaneous_expenses')->whereBetween('expense_date', $range)->sum('amount');
            $expenditure = $bill + $diesel + $misc;
            $balance = (float) UtilityStats::transactions($start, $end, 'owner', null)->sum('amount') - $expenditure;
            return response()->json([
                'message' => 'Electricity bill saved.',
                'in_period' => $data['bill_date'] >= $start && $data['bill_date'] <= $end,
                'bill' => $data + [
                    'id' => $billId,
                    'display_date' => AdminDate::date($data['bill_date']),
                    'delete_url' => route('admin.utility-stats.electricity-bill.delete', $billId),
                ],
                'totals' => compact('bill', 'diesel', 'misc', 'expenditure', 'balance'),
            ], 201);
        }
        return back()->with('success','Electricity bill saved.');
    }

    public function deleteUtilityBill(Request $request, $id)
    {
        $period = $request->validate([
            'report_start_date' => 'required|date_format:Y-m-d',
            'report_end_date' => 'required|date_format:Y-m-d|after_or_equal:report_start_date',
        ]);
        $deleted = DB::table('power_utility_bills')->where('id', $id)->delete();
        abort_unless($deleted, 404, 'Electricity bill not found.');

        $start = $period['report_start_date'];
        $end = $period['report_end_date'];
        $range = [$start, $end];
        $bill = (float) DB::table('power_utility_bills')->whereBetween('bill_date', $range)->sum('amount');
        $diesel = (float) DB::table('power_diesel_purchases')->whereBetween('purchase_date', $range)->sum('total_cost');
        $misc = (float) DB::table('power_miscellaneous_expenses')->whereBetween('expense_date', $range)->sum('amount');
        $expenditure = $bill + $diesel + $misc;
        $balance = (float) UtilityStats::transactions($start, $end, 'owner', null)->sum('amount') - $expenditure;

        return response()->json([
            'message' => 'Electricity bill deleted.',
            'totals' => compact('bill', 'diesel', 'misc', 'expenditure', 'balance'),
        ]);
    }

    public function diesel(Request $request)
    {
        $data=$request->validate([
            'purchase_date'=>'required|date','litres'=>'nullable|numeric|min:0',
            'total_cost'=>'required|numeric|min:0','supplier'=>'nullable|string|max:255',
            'notes'=>'nullable|string|max:2000',
            'receipt'=>'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'receipts'=>'nullable|array|max:10',
            'receipts.*'=>'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);
        $period = $request->expectsJson() ? $request->validate([
            'report_start_date' => 'required_with:report_end_date|date_format:Y-m-d',
            'report_end_date' => 'required_with:report_start_date|date_format:Y-m-d|after_or_equal:report_start_date',
        ]) : [];
        $files = array_values($data['receipts'] ?? []);
        if (isset($data['receipt'])) array_unshift($files, $data['receipt']);
        if (count($files) > 10 || array_sum(array_map(fn ($file) => $file->getSize(), $files)) > 10 * 1024 * 1024) {
            throw ValidationException::withMessages(['receipts' => 'Select at most 10 receipts, up to 10 MB total.']);
        }
        unset($data['receipt'], $data['receipts']);
        $data['purchase_date'] = Carbon::parse($data['purchase_date'])->toDateString();
        $stored = [];
        try {
            foreach ($files as $file) {
                $path = $file->store('utility-stats/diesel-receipts', 'local');
                abort_unless($path, 500, 'Unable to save receipt.');
                $stored[] = ['path' => $path, 'name' => $file->getClientOriginalName()];
            }
            if ($stored) {
                $data['receipt_path'] = $stored[0]['path'];
                $data['receipt_name'] = $stored[0]['name'];
            }
            if (count($stored) > 1) $data['receipt_attachments'] = json_encode(array_slice($stored, 1), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            [$id, $totals] = DB::transaction(function () use ($data, $period) {
                $id = DB::table('power_diesel_purchases')->insertGetId($data+['created_at'=>now(),'updated_at'=>now()]);
                if (!$period) return [$id, null];
                $start = $period['report_start_date'];
                $end = $period['report_end_date'];
                $diesel = DB::table('power_diesel_purchases')->whereBetween('purchase_date', [$start, $end])->sum('total_cost');
                $expenditure = $diesel
                    + DB::table('power_utility_bills')->whereBetween('bill_date', [$start, $end])->sum('amount')
                    + DB::table('power_miscellaneous_expenses')->whereBetween('expense_date', [$start, $end])->sum('amount');
                $balance = UtilityStats::transactions($start, $end)->sum('amount') - $expenditure;
                return [$id, compact('diesel', 'expenditure', 'balance')];
            });
        } catch (\Throwable $error) {
            if ($stored) Storage::disk('local')->delete(array_column($stored, 'path'));
            throw $error;
        }
        if ($request->expectsJson()) {
            $inPeriod = !$period || ($data['purchase_date'] >= $period['report_start_date'] && $data['purchase_date'] <= $period['report_end_date']);
            return response()->json([
                'message' => $inPeriod ? 'Diesel purchase saved.' : 'Diesel purchase saved outside the selected report period.',
                'in_period' => $inPeriod,
                'purchase' => [
                    'id' => $id, 'purchase_date' => $data['purchase_date'], 'litres' => $data['litres'] ?? null,
                    'display_date' => AdminDate::date($data['purchase_date']),
                    'total_cost' => $data['total_cost'], 'supplier' => $data['supplier'] ?? null,
                    'receipt_url' => isset($data['receipt_path']) ? route('admin.utility-stats.receipt', $id) : null,
                    'receipts' => $this->dieselReceiptLinks((object) (['id' => $id] + $data)),
                ],
                'totals' => $totals,
            ], 201);
        }
        return back()->with('success','Diesel purchase saved.');
    }

    private function dieselReceipts($purchase): array
    {
        if (empty($purchase->receipt_path)) return [];
        $additional = json_decode($purchase->receipt_attachments ?? '[]', true);
        return array_merge([['path' => $purchase->receipt_path, 'name' => $purchase->receipt_name ?: 'receipt']], $additional ?? []);
    }

    private function dieselReceiptLinks($purchase): array
    {
        $links = [];
        foreach ($this->dieselReceipts($purchase) as $index => $file) {
            $parameters = ['id' => $purchase->id] + ($index ? ['attachment' => $index] : []);
            $links[] = ['name' => $file['name'], 'url' => route('admin.utility-stats.receipt', $parameters)];
        }
        return $links;
    }

    public function receipt(Request $request, $id)
    {
        $index = $request->query('attachment', '0');
        abort_unless(is_string($index) && preg_match('/^[0-9]$/D', $index), 404);
        $purchase = DB::table('power_diesel_purchases')->find($id);
        $file = $this->dieselReceipts($purchase)[(int) $index] ?? null;
        abort_unless($file && Storage::disk('local')->exists($file['path']), 404);
        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    public function miscellaneous(Request $request)
    {
        $data=$request->validate([
            'expense_date'=>'required|date',
            'items'=>'required|array|min:1|max:100',
            'items.*.description'=>'required|string|max:255',
            'items.*.amount'=>'required|numeric|min:0.01',
            'items.*.category'=>'nullable|in:generator_maintenance,repair_maintenance,other',
        ]);
        DB::transaction(function () use ($data) {
            foreach ($data['items'] as $item) {
                DB::table('power_miscellaneous_expenses')->insert([
                    'expense_date'=>$data['expense_date'], 'description'=>$item['description'],
                    'amount'=>$item['amount'],'category'=>$item['category'] ?? 'other','created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        });
        return back()->with('success',count($data['items']).' miscellaneous expenses saved.');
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

    public function pdf(Request $request)
    {
        list($month,$start,$end)=UtilityStats::range($request);
        list($scope,$unit)=$this->scope($request);
        $rows=UtilityStats::transactions($start,$end,$scope,$unit)->orderBy('external_label')->orderBy('token_date')->get();
        $dieselRows=$scope==='owner'?DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->orderBy('purchase_date')->get():collect();
        $miscRows=$scope==='owner'?DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->orderBy('expense_date')->get():collect();
        $billRows=$scope==='owner'?DB::table('power_utility_bills')->whereBetween('bill_date',[$start,$end])->orderBy('bill_date')->get():collect();
        $serviceCharge = $this->apartmentServiceCharge($scope, $unit, $end);
        $apartmentExpenses = ApartmentMiscellaneousExpenses::forReport($scope, $unit, $start, $end);
        return app('dompdf.wrapper')->loadView('admin.power-stats.pdf',compact('start','end','scope','unit','rows','dieselRows','miscRows','billRows','serviceCharge','apartmentExpenses'))->setPaper('a4','landscape')->download('utility-stats-'.$scope.'-'.$start.'-'.$end.'.pdf');
    }
}
