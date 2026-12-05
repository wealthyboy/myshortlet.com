<?php

namespace App\Http\Controllers\Admin\PowerStats;

use App\Http\Controllers\Controller;
use App\Models\ServiceChargeTransaction;
use App\Services\PowerStats\ServiceChargeImporter;
use App\Support\ApartmentMiscellaneousExpenses;
use App\Support\UtilityStats;
use App\Support\ServiceChargeBalance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ServiceChargeController extends Controller
{
    public function reports(Request $request)
    {
        $filters = $request->validate(['scope' => 'nullable|in:all_apartments,apartment',
            'start_date' => 'nullable|date_format:Y-m-d', 'end_date' => 'nullable|date_format:Y-m-d',
            'q' => 'nullable|string|max:100']);
        $query = DB::table('service_charge_saved_reports');
        if (!empty($filters['scope'])) $query->where('scope', $filters['scope']);
        if (!empty($filters['start_date'])) $query->where('end_date', '>=', $filters['start_date']);
        if (!empty($filters['end_date'])) $query->where('start_date', '<=', $filters['end_date']);
        if (!empty($filters['q'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('title', 'like', '%'.$filters['q'].'%')->orWhere('unit', 'like', '%'.$filters['q'].'%');
            });
        }
        $reports = $query->latest('id')->paginate(20)->appends($request->query());
        $stats = DB::table('service_charge_saved_reports')->selectRaw("COUNT(*) total, SUM(CASE WHEN scope = 'apartment' THEN 1 ELSE 0 END) apartments, SUM(CASE WHEN scope = 'all_apartments' THEN 1 ELSE 0 END) all_apartments")->first();
        return view('admin.service-charge.reports', compact('reports', 'stats') + $this->syncStatus());
    }

    public function create(Request $request)
    {
        $data = $this->period($request);
        $query = $data['query'];
        $breakdown = (clone $query)->selectRaw('apartment_key, COUNT(*) as transaction_count, SUM(debit) as billed, SUM(credit) as paid')
            ->groupBy('apartment_key')->orderBy('apartment_key')->get();
        $summary = $this->totals($breakdown->sum('billed'), $breakdown->sum('paid'), $breakdown->sum('transaction_count'));
        $balances = ServiceChargeBalance::byApartment($data['unit']);
        $summary['balance'] = round($balances->sum('balance'), 2);
        $periodBreakdown = $breakdown->keyBy('apartment_key');
        $breakdown = $balances->map(function ($balance, $key) use ($periodBreakdown) {
            $row = $periodBreakdown->get($key, (object) ['apartment_key'=>$key, 'transaction_count'=>0, 'billed'=>0, 'paid'=>0]);
            $row->balance = $balance->balance;
            return $row;
        })->values();
        $rows = $query->orderByDesc('tstamp')->orderByDesc('id')->paginate(30)->appends($request->query());
        unset($data['query']);
        $data['apartmentExpenses'] = ApartmentMiscellaneousExpenses::forReport($data['scope'], $data['unit'], $data['start'], $data['end']);
        return view('admin.service-charge.create', $data + compact('rows', 'breakdown', 'summary') + $this->syncStatus());
    }

    public function save(Request $request)
    {
        $request->validate(['start_date' => 'required|date_format:Y-m-d', 'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date']);
        $data = $this->period($request);
        $rows = $data['query']->orderBy('apartment_key')->orderBy('tstamp')->orderBy('id')->get();
        unset($data['query']);
        $summary = $this->totals($rows->sum('debit'), $rows->sum('credit'), $rows->count());
        $balances = ServiceChargeBalance::byApartment($data['unit']);
        $summary['balance'] = round($balances->sum('balance'), 2);
        $periodGroups = $rows->groupBy('apartment_key');
        $groups = $balances->map(function ($balance, $key) use ($periodGroups) { return $periodGroups->get($key, collect()); });
        $title = $data['scope'] === 'apartment' ? UtilityStats::display($data['unit']) : 'All Apartments';
        $data['apartmentExpenses'] = ApartmentMiscellaneousExpenses::forReport($data['scope'], $data['unit'], $data['start'], $data['end']);
        $pdf = app('dompdf.wrapper')->loadView('admin.service-charge.pdf', $data + compact('rows', 'summary', 'groups', 'title', 'balances'))->setPaper('a4', 'landscape')->output();
        $path = 'service-charge/generated/'.Str::uuid().'.pdf';
        abort_unless(Storage::disk('local')->put($path, $pdf), 500, 'Unable to save report PDF.');
        try {
            DB::table('service_charge_saved_reports')->insert([
                'title' => $title, 'scope' => $data['scope'], 'unit' => $data['unit'],
                'start_date' => $data['start'], 'end_date' => $data['end'],
                'transaction_count' => $summary['count'], 'total_billed' => $summary['billed'],
                'payments_received' => $summary['paid'], 'net_movement' => $summary['net'],
                'outstanding_balance' => $summary['balance'],
                'file_path' => $path, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        return redirect()->route('admin.service-charge.index')->with('success', 'Service Charge report generated and saved.');
    }

    public function download($id)
    {
        $report = DB::table('service_charge_saved_reports')->find($id);
        abort_unless($report && Storage::disk('local')->exists($report->file_path), 404);
        return Storage::disk('local')->download($report->file_path, 'service-charge-'.$report->start_date.'-to-'.$report->end_date.'-'.$id.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function delete($id)
    {
        [$report, $miscCount] = DB::transaction(function () use ($id) {
            $report = DB::table('service_charge_saved_reports')->lockForUpdate()->find($id);
            abort_unless($report, 404);
            $miscCount = ApartmentMiscellaneousExpenses::deleteForReport($report);
            DB::table('service_charge_saved_reports')->where('id', $id)->delete();
            return [$report, $miscCount];
        });
        Storage::disk('local')->delete($report->file_path);
        return redirect()->route('admin.service-charge.index')
            ->with('success', "Saved report deleted. Miscellaneous expenses removed: {$miscCount}. Imported transactions were not changed.");
    }

    public function refresh(ServiceChargeImporter $importer)
    {
        try {
            return back()->with('success', number_format($importer->import()).' Service Charge transactions processed.');
        } catch (RuntimeException $error) {
            return back()->withErrors(['sync' => $error->getMessage()]);
        }
    }

    private function syncStatus(): array
    {
        $runs = DB::table('service_charge_sync_runs');
        return ['lastSync' => (clone $runs)->where('status', 'completed')->max('finished_at'),
            'lastRun' => $runs->whereIn('status', ['completed', 'failed'])->latest('id')->first()];
    }

    private function period(Request $request): array
    {
        $request->validate(['scope' => 'nullable|in:all_apartments,apartment', 'unit' => 'nullable|string|max:100']);
        [, $start, $end] = UtilityStats::range($request);
        $scope = $request->input('scope', 'all_apartments');
        $unit = $scope === 'apartment' ? UtilityStats::normalized($request->input('unit')) : null;
        abort_if($scope === 'apartment' && !isset(UtilityStats::UNITS[$unit]), 422, 'Select an apartment.');
        $query = ServiceChargeTransaction::query()
            ->where('tstamp', '>=', $start.' 00:00:00')->where('tstamp', '<', \Carbon\Carbon::parse($end)->addDay()->toDateString().' 00:00:00');
        if ($unit !== null) $query->where('apartment_key', $unit);
        return compact('start', 'end', 'scope', 'unit', 'query');
    }

    private function totals($billed, $paid, $count): array
    {
        return ['count' => (int) $count, 'billed' => round((float) $billed, 2), 'paid' => round((float) $paid, 2), 'net' => round($paid - $billed, 2)];
    }
}
