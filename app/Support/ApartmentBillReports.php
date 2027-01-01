<?php
namespace App\Support;

use App\Models\ApartmentBill;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ApartmentBillReports
{
    public static function sync(ApartmentBill $bill): bool
    {
        $unit = null;
        foreach (UtilityStats::UNITS as $key => $labels) {
            if (strcasecmp(trim($bill->apartment_name), $labels[1]) === 0) $unit = $key;
        }
        // These ledgers are denominated in NGN. Never silently mix currencies.
        if ($bill->currency !== 'NGN' || !$unit) {
            foreach (['power_estimated_utility_bills','service_charge_transactions'] as $source) {
                if (Schema::hasColumn($source, 'apartment_bill_id')) DB::table($source)->where('apartment_bill_id',$bill->id)->delete();
            }
            return false;
        }
        $table = $bill->charge_type === 'service_charge' ? 'service_charge_transactions' : 'power_estimated_utility_bills';
        if (!Schema::hasColumn($table, 'apartment_bill_id')) return false;
        DB::transaction(function () use ($bill, $unit, $table) {
            DB::table('apartment_bills')->where('id', $bill->id)->lockForUpdate()->first();
            $amount = number_format($bill->total_minor / 100, 2, '.', '');
            $description = $bill->reference.' · '.$bill->starts_on->format('Y-m-d').' to '.$bill->ends_on->format('Y-m-d');
            $values = $table === 'power_estimated_utility_bills'
                ? ['unit'=>$unit,'bill_date'=>$bill->starts_on->format('Y-m-d'),'amount'=>$amount,'description'=>$description]
                : ['transid'=>'AVM-BILL-'.$bill->id,'acctid'=>$unit,'apartment_key'=>$unit,'description'=>'Service Charge · '.$description,
                    'credit'=>0,'debit'=>$amount,'balance'=>$amount,'tstamp'=>$bill->starts_on->format('Y-m-d').' 00:00:00',
                    'raw_record'=>json_encode(['source'=>'apartment_bill','id'=>$bill->id,'items'=>$bill->items])];
            $existing = DB::table($table)->where('apartment_bill_id', $bill->id)->first();
            if ($existing) DB::table($table)->where('id', $existing->id)->update($values + ['updated_at'=>now()]);
            else DB::table($table)->insert($values + ['apartment_bill_id'=>$bill->id,'created_at'=>now(),'updated_at'=>now()]);
            $other = $table === 'power_estimated_utility_bills' ? 'service_charge_transactions' : 'power_estimated_utility_bills';
            if (Schema::hasColumn($other, 'apartment_bill_id')) DB::table($other)->where('apartment_bill_id',$bill->id)->delete();
        });
        return true;
    }
}
