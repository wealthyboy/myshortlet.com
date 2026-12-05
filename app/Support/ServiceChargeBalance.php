<?php
namespace App\Support;
use Illuminate\Support\Facades\DB;
final class ServiceChargeBalance
{
    /** Current ledger balance: positive is owed, negative is credit. No report-date filter. */
    public static function byApartment($unit = null)
    {
        return DB::table('service_charge_transactions')
            ->when($unit !== null, function ($query) use ($unit) { $query->where('apartment_key', UtilityStats::normalized($unit)); })
            ->selectRaw('apartment_key, COALESCE(SUM(debit), 0) as billed, COALESCE(SUM(credit), 0) as paid, COUNT(*) as transaction_count')
            ->groupBy('apartment_key')->orderBy('apartment_key')->get()->map(function ($row) {
                $row->balance = round((float) $row->billed - (float) $row->paid, 2);
                return $row;
            })->keyBy('apartment_key');
    }
}
