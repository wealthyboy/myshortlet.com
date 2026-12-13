<?php
namespace App\Support;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UtilityStats
{
    public const UNITS = [
        'AFLOOR1'=>['AM1','Mars'], 'AFLOOR3'=>['AM2','Nor'],
        'B1FLOOR1'=>['BM1','Ner'], 'B2FLOOR1'=>['BM2','Mercury'],
        'B1FLOOR3'=>['BM3','Earth'], 'B2FLOOR3'=>['BM4','BM-Luxury'],
        'BFLOOR5'=>['BF1','Cannes'], 'BFLOOR6'=>['BF2','Gates'],
        'BFLOOR7'=>['BF3','Mayfair'], 'BFLOOR8'=>['BF4','The Pearl'],
        'BFLOOR9'=>['BF5','Eiffel'], 'C1FLOOR1'=>['CM1','Sanctuary'],
        'C2FLOOR1'=>['CM2','Le-Maison'], 'C1FLOOR3'=>['CM3','Stanmore'],
        'C2FLOOR3'=>['CM4','Black-Onyx'], 'CFLOOR5'=>['CF1','Elysium'],
        'CFLOOR6'=>['CF2','Brentwood'], 'CFLOOR7'=>['CF3','Parklane'],
        'CFLOOR8'=>['CF4','Senna'], 'CFLOOR9'=>['CF5','Ascot'],
        'DFLOOR1'=>['DM1','Du-Louvre'], 'DFLOOR3'=>['DM2','Theodora'],
    ];

    public static function normalized($value)
    {
        $key = strtoupper(trim((string) $value));
        // Vendor labels sometimes include the extra O in C2FLOOOR1.
        return $key === 'C2FLOOOR1' ? 'C2FLOOR1' : $key;
    }

    public static function display($value)
    {
        $key = self::normalized($value);
        return isset(self::UNITS[$key]) ? self::UNITS[$key][0].' — '.self::UNITS[$key][1] : ($value ?: 'Unmapped');
    }

    public static function range(Request $request)
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$request->input('month')) ? $request->input('month') : now()->format('Y-m');
        $first = Carbon::createFromFormat('!Y-m-d', $month.'-01');
        $start = $request->input('start_date', $first->toDateString());
        $end = $request->input('end_date', $first->copy()->endOfMonth()->toDateString());
        if (!self::validDate($start) || !self::validDate($end) || $start > $end) {
            abort(422, 'Invalid date range.');
        }
        return [$month, $start, $end];
    }

    private static function validDate($date)
    {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return false;
        try { return Carbon::createFromFormat('!Y-m-d', $date)->format('Y-m-d') === $date; }
        catch (\Throwable $e) { return false; }
    }

    public static function formatReading($value): string
    {
        return $value === null ? '—' : rtrim(rtrim(number_format($value, 4), '0'), '.');
    }

    public static function vendingTotals(Builder $transactions): object
    {
        return (clone $transactions)
            ->selectRaw('COUNT(*) AS transactions, COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(cost), 0) AS cost, COALESCE(SUM(kwh), 0) AS kwh')
            ->first();
    }

    public static function vendingByMeter(Builder $transactions): Collection
    {
        return $transactions
            ->selectRaw("COALESCE(NULLIF(external_label, ''), NULLIF(account, ''), meter_number, 'Unmapped') AS label")
            ->selectRaw('meter_number, COUNT(*) AS transactions, SUM(amount) AS amount, SUM(cost) AS cost, SUM(kwh) AS kwh')
            ->groupBy('label', 'meter_number')
            ->orderBy('label')->orderBy('meter_number')
            ->get();
    }

    public static function vendingByApartment(string $start, string $end): Collection
    {
        return self::transactions($start, $end, 'all_apartments')
            ->selectRaw('account, external_label, COUNT(*) AS transactions, SUM(amount) AS amount, SUM(cost) AS cost, SUM(kwh) AS kwh')
            ->groupBy('account', 'external_label')
            ->get()
            ->groupBy(static function ($row) {
                $account = self::normalized($row->account);

                return isset(self::UNITS[$account]) ? $account : self::normalized($row->external_label);
            })
            ->map(static function ($rows) {
                return [
                    'transactions' => $rows->sum('transactions'),
                    'amount' => $rows->sum('amount'),
                    'cost' => $rows->sum('cost'),
                    'kwh' => $rows->sum('kwh'),
                ];
            })
            ->sortKeys();
    }

    public static function transactions($start, $end, $scope = 'owner', $unit = null)
    {
        $query = DB::table('power_transactions')->where('token_date','>=',$start.' 00:00:00')->where('token_date','<=',$end.' 23:59:59');
        if ($scope === 'apartment') {
            $unit = self::normalized($unit);
            if (!array_key_exists($unit, self::UNITS)) abort(422, 'Select an apartment.');
            $labels = [$unit];
            if ($unit === 'C2FLOOR1') $labels[] = 'C2FLOOOR1';
            $query->where(function ($q) use ($labels) {
                $q->whereIn(DB::raw('UPPER(TRIM(external_label))'), $labels)
                  ->orWhereIn(DB::raw('UPPER(TRIM(account))'), $labels);
            });
        } elseif ($scope === 'all_apartments') {
            $labels = array_keys(self::UNITS);
            $labels[] = 'C2FLOOOR1';
            $query->where(function ($q) use ($labels) {
                $q->whereIn(DB::raw('UPPER(TRIM(external_label))'), $labels)
                  ->orWhereIn(DB::raw('UPPER(TRIM(account))'), $labels);
            });
        }
        return $query;
    }
}
