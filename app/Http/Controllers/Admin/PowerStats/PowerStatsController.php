<?php
namespace App\Http\Controllers\Admin\PowerStats;

use App\Http\Controllers\Controller;
use App\Services\PowerStats\PowerImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PowerStatsController extends Controller
{
    public function index(Request $request)
    {
        $month = preg_match('/^\d{4}-\d{2}$/', $request->get('month','')) ? $request->get('month') : now()->format('Y-m');
        $start = $month.'-01'; $end = date('Y-m-d',strtotime($start.' +1 month'));
        $base=DB::table('power_transactions')->where('token_date','>=',$start)->where('token_date','<',$end);
        $summary=(clone $base)->selectRaw('COUNT(*) as transactions, COALESCE(SUM(amount),0) as amount, COALESCE(SUM(cost),0) as cost, COALESCE(SUM(kwh),0) as kwh')->first();
        $byMeter=(clone $base)->selectRaw('COALESCE(NULLIF(external_label,\'\'), meter_number, \'Unmapped\') as label, COUNT(*) as transactions, SUM(amount) as amount, SUM(cost) as cost, SUM(kwh) as kwh')->groupBy('label')->orderBy('label')->get();
        $transactions=(clone $base)->orderBy('token_date','desc')->paginate(40)->appends(['month'=>$month]);
        $diesel=DB::table('power_diesel_purchases')->where('purchase_date','>=',$start)->where('purchase_date','<',$end)->sum('total_cost');
        $sync=DB::table('power_sync_runs')->orderBy('id','desc')->first();
        $meters=DB::table('power_meters')->orderBy('external_label')->get();
        return view('admin.power-stats.index',compact('month','summary','byMeter','transactions','diesel','sync','meters'));
    }
    public function importCsv(Request $request,PowerImporter $importer)
    {
        $request->validate(['file'=>'required|file|mimes:csv,txt|max:20480']);
        try { $count=$importer->importCsv($request->file('file')->getRealPath()); return back()->with('success',"Imported/updated {$count} rows."); }
        catch (\Throwable $e) { return back()->withErrors(['import'=>$e->getMessage()]); }
    }
    public function sync(PowerImporter $importer)
    {
        try { $importer->import('manual'); return back()->with('success','Synchronization completed.'); }
        catch (\Throwable $e) { return back()->withErrors(['sync'=>$e->getMessage()]); }
    }
    public function diesel(Request $request)
    {
        $data=$request->validate(['purchase_date'=>'required|date','litres'=>'nullable|numeric|min:0','total_cost'=>'required|numeric|min:0','supplier'=>'nullable|string|max:255','notes'=>'nullable|string|max:2000']);
        DB::table('power_diesel_purchases')->insert($data+['created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Diesel purchase saved.');
    }
    public function meter(Request $request)
    {
        $data=$request->validate(['external_label'=>'required|string|max:255','meter_number'=>'nullable|string|max:255','unit_name'=>'required|string|max:255','unit_type'=>'required|in:apartment,boutique,restaurant']);
        DB::table('power_meters')->updateOrInsert(['external_label'=>$data['external_label']],$data+['updated_at'=>now()]);
        return back()->with('success','Meter mapping saved.');
    }
    public function csv(Request $request)
    {
        $month=preg_match('/^\d{4}-\d{2}$/',$request->get('month',''))?$request->get('month'):now()->format('Y-m');
        $filename='power-stats-'.$month.'.csv';
        return response()->streamDownload(function() use($month){
            $out=fopen('php://output','w');
            fputcsv($out,['Account','Meter No','Apartment/Label','Amount','Cost','Token Date','Tariff','kWh','Payment Ref','Token','Token Reference','Additional Fields']);
            DB::table('power_transactions')->where('token_date','>=',$month.'-01')->where('token_date','<',date('Y-m-d',strtotime($month.'-01 +1 month')))->orderBy('id')->chunk(300,function($rows)use($out){foreach($rows as $r) fputcsv($out,[$r->account,$r->meter_number,$r->external_label,$r->amount,$r->cost,$r->token_date,$r->tariff,$r->kwh,$r->payment_ref,$r->token,$r->token_reference,$r->raw_fields]);});
            fclose($out);
        },$filename,['Content-Type'=>'text/csv']);
    }
    public function pdf(Request $request)
    {
        $month=preg_match('/^\d{4}-\d{2}$/',$request->get('month',''))?$request->get('month'):now()->format('Y-m');
        $start=$month.'-01';$end=date('Y-m-d',strtotime($start.' +1 month'));
        $rows=DB::table('power_transactions')->where('token_date','>=',$start)->where('token_date','<',$end)->orderBy('external_label')->orderBy('token_date')->get();
        $diesel=DB::table('power_diesel_purchases')->where('purchase_date','>=',$start)->where('purchase_date','<',$end)->sum('total_cost');
        return app('dompdf.wrapper')->loadView('admin.power-stats.pdf',compact('month','rows','diesel'))->setPaper('a4','landscape')->download('power-stats-'.$month.'.pdf');
    }
}
