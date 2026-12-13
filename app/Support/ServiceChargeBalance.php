<?php
namespace App\Support;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
final class ServiceChargeBalance
{
    /** The ledger balance uses all dates. An optional cutoff adds credits for that calendar year. */
    public static function byApartment($unit = null, ?Carbon $creditThrough = null)
    {
        return DB::table('service_charge_transactions')
            ->when($unit !== null, function ($query) use ($unit) { $query->where('apartment_key', UtilityStats::normalized($unit)); })
            ->selectRaw('apartment_key, COALESCE(SUM(debit), 0) as billed, COALESCE(SUM(credit), 0) as paid, COUNT(*) as transaction_count')
            ->when($creditThrough, function ($query) use ($creditThrough) {
                $query->selectRaw(
                    'COALESCE(SUM(CASE WHEN tstamp >= ? AND tstamp < ? THEN credit ELSE 0 END), 0) AS year_to_date_credits',
                    [$creditThrough->copy()->startOfYear(), $creditThrough->copy()->addDay()->startOfDay()]
                );
            })
            ->groupBy('apartment_key')->orderBy('apartment_key')->get()->map(function ($row) {
                $row->balance = round((float) $row->billed - (float) $row->paid, 2);
                return $row;
            })->keyBy('apartment_key');
    }
}
