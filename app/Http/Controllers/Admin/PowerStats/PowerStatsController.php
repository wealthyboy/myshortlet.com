<?php
namespace App\Http\Controllers\Admin\PowerStats;

use App\Http\Controllers\Controller;
use App\Services\PowerStats\PowerImporter;
use App\Support\UtilityStats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
        $stats = DB::table('power_saved_reports')->selectRaw("COUNT(*) as total, SUM(CASE WHEN scope = 'owner' THEN 1 ELSE 0 END) as owners, SUM(CASE WHEN scope = 'apartment' THEN 1 ELSE 0 END) as apartments, SUM(CASE WHEN scope = 'all_apartments' THEN 1 ELSE 0 END) as all_apartments")->first();
        return view('admin.power-stats.reports', compact('reports', 'stats'));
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

        $pdf = app('dompdf.wrapper')->loadView('admin.power-stats.pdf', compact('start','end','scope','unit','rows','dieselRows','miscRows','billRows'))->setPaper('a4','landscape')->output();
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
        $report = DB::table('power_saved_reports')->where('id', $id)->first();
        if (!$report) abort(404);
        DB::table('power_saved_reports')->where('id', $id)->delete();
        Storage::disk('local')->delete($report->file_path);
        return redirect()->route('admin.utility-stats.index')->with('success', 'Saved report deleted. Source transactions and expenses were not changed.');
    }

    private function scope(Request $request)
    {
        $scope = $request->input('scope', 'owner');
        if (!in_array($scope, ['owner','all_apartments','apartment'], true)) abort(422, 'Invalid report type.');
        $unit = $request->input('unit');
        if ($scope === 'apartment' && !array_key_exists(UtilityStats::normalized($unit), UtilityStats::UNITS)) abort(422, 'Select a valid apartment.');
        return [$scope,$unit];
    }

    public function index(Request $request)
    {
        list($month,$start,$end) = UtilityStats::range($request);
        list($scope,$unit) = $this->scope($request);
        $base = UtilityStats::transactions($start,$end,$scope,$unit);
        $summary = (clone $base)->selectRaw('COUNT(*) as transactions, COALESCE(SUM(amount),0) as amount, COALESCE(SUM(cost),0) as cost, COALESCE(SUM(kwh),0) as kwh')->first();
        $byMeter = (clone $base)->selectRaw("COALESCE(NULLIF(external_label,''), meter_number, 'Unmapped') as label, COUNT(*) as transactions, SUM(amount) as amount, SUM(cost) as cost, SUM(kwh) as kwh")->groupBy('label')->orderBy('label')->get();
        $transactions = (clone $base)->orderBy('token_date','desc')->paginate(40)->appends($request->only(['month','start_date','end_date','scope','unit']));
        $diesel = $scope === 'owner' ? DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->sum('total_cost') : 0;
        $misc = $scope === 'owner' ? DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->sum('amount') : 0;
        $dieselRows = $scope === 'owner' ? DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->orderBy('purchase_date','desc')->get() : collect();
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
        return view('admin.power-stats.index',compact('month','start','end','scope','unit','summary','byMeter','transactions','diesel','misc','dieselRows','miscRows','sync','meters','allCount','electricityBill','billRows','repairMaintenance','generatorMaintenance','otherMisc','totalPowerExpenditure','powerBalance'));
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
        DB::table('power_utility_bills')->insert($data + ['created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Electricity bill saved.');
    }

    public function diesel(Request $request)
    {
        $data=$request->validate([
            'purchase_date'=>'required|date','litres'=>'nullable|numeric|min:0',
            'total_cost'=>'required|numeric|min:0','supplier'=>'nullable|string|max:255',
            'notes'=>'nullable|string|max:2000',
            'receipt'=>'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);
        unset($data['receipt']);
        if ($request->hasFile('receipt')) {
            $file=$request->file('receipt');
            $data['receipt_path']=$file->store('utility-stats/diesel-receipts','local');
            $data['receipt_name']=$file->getClientOriginalName();
        }
        DB::table('power_diesel_purchases')->insert($data+['created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Diesel purchase saved.');
    }

    public function receipt($id)
    {
        $purchase=DB::table('power_diesel_purchases')->where('id',$id)->first();
        if (!$purchase || !$purchase->receipt_path || !Storage::disk('local')->exists($purchase->receipt_path)) abort(404);
        return Storage::disk('local')->download($purchase->receipt_path,$purchase->receipt_name ?: 'receipt');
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

    public function pdf(Request $request)
    {
        list($month,$start,$end)=UtilityStats::range($request);
        list($scope,$unit)=$this->scope($request);
        $rows=UtilityStats::transactions($start,$end,$scope,$unit)->orderBy('external_label')->orderBy('token_date')->get();
        $dieselRows=$scope==='owner'?DB::table('power_diesel_purchases')->whereBetween('purchase_date',[$start,$end])->orderBy('purchase_date')->get():collect();
        $miscRows=$scope==='owner'?DB::table('power_miscellaneous_expenses')->whereBetween('expense_date',[$start,$end])->orderBy('expense_date')->get():collect();
        $billRows=$scope==='owner'?DB::table('power_utility_bills')->whereBetween('bill_date',[$start,$end])->orderBy('bill_date')->get():collect();
        return app('dompdf.wrapper')->loadView('admin.power-stats.pdf',compact('start','end','scope','unit','rows','dieselRows','miscRows','billRows'))->setPaper('a4','landscape')->download('utility-stats-'.$scope.'-'.$start.'-'.$end.'.pdf');
    }
}
