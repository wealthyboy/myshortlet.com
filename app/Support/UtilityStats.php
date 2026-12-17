<?php
namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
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

    public const COMMERCIAL_UNITS = [
        'BOUTIQUE' => 'Boutique',
        'RESTAURANT' => 'Restaurant',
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
        if ($value === null) {
            return '—';
        }

        return is_numeric($value) ? rtrim(rtrim(number_format($value, 4), '0'), '.') : (string) $value;
    }

    public static function balanceClass(float $amount): string
    {
        $amount = round($amount, 2);

        return $amount > 0 ? 'utility-profit' : ($amount < 0 ? 'utility-loss' : '');
    }

    public static function vendingTotals(Builder $transactions): object
    {
        return (clone $transactions)
            ->selectRaw('COUNT(*) AS transactions, COALESCE(SUM(amount), 0) AS amount, COALESCE(SUM(cost), 0) AS cost, COALESCE(SUM(kwh), 0) AS kwh')
            ->first();
    }

    public static function yearlySummary(CarbonImmutable $through, ?CarbonImmutable $from = null): array
    {
        $from ??= $through->startOfYear();
        $start = $from->toDateString();
        $end = $through->toDateString();

        $months = [];
        foreach (self::savedOwnerPeriods($start, $end) as $saved) {
            $periodStart = CarbonImmutable::parse($saved->start_date);
            $isFullMonth = $periodStart->day === 1 && $periodStart->endOfMonth()->toDateString() === $saved->end_date;
            $vended = round($saved->electricity_vended, 2);
            $estimate = $saved->estimated_billing_total ?? $saved->linked_estimated_billing_total ?? 0;
            $revenue = round($vended + $estimate, 2);
            $bill = round($saved->bill_total, 2);
            $dieselCost = round($saved->diesel_total, 2);
            $miscCost = round($saved->misc_total, 2);
            $expenses = round($bill + $dieselCost + $miscCost, 2);
            $months[] = [
                'month' => $periodStart->format('Y-m'),
                'label' => $isFullMonth ? $periodStart->format('F Y') : AdminDate::range($saved->start_date, $saved->end_date),
                'transactions' => (int) $saved->transaction_count,
                'tariff_range' => self::savedTariffRange($saved),
                'vended' => $vended,
                'cost' => round($saved->electricity_cost, 2),
                'bill' => $bill,
                'diesel' => $dieselCost,
                'misc' => $miscCost,
                'revenue' => $revenue,
                'expenses' => $expenses,
                'balance' => round($revenue - $expenses, 2),
            ];
        }

        $totals = ['transactions' => array_sum(array_column($months, 'transactions'))];
        foreach (['vended', 'cost', 'bill', 'diesel', 'misc', 'revenue', 'expenses', 'balance'] as $field) {
            $totals[$field] = round(array_sum(array_column($months, $field)), 2);
        }

        return compact('start', 'end', 'months', 'totals') + ['saved_owner_reports_only' => true];
    }

    private static function savedTariffRange(object $report): array
    {
        if ($report->vending_tariff_range !== null) {
            return json_decode($report->vending_tariff_range, true, 512, JSON_THROW_ON_ERROR);
        }

        if (!$report->transaction_count) {
            return ['min' => null, 'max' => null];
        }

        // Older monthly reports kept these readings in the PDF without a tariff snapshot.
        $rates = self::transactions($report->start_date, $report->end_date)
            ->selectRaw('MIN(tariff) AS min_rate, MAX(tariff) AS max_rate')
            ->first();

        return ['min' => $rates->min_rate, 'max' => $rates->max_rate];
    }

    private static function savedOwnerPeriods(string $start, string $end): Collection
    {
        $linkedEstimates = UtilityReportEntries::linkedEstimates()
            ->whereColumn('power_report_entries.report_id', 'power_saved_reports.id')
            ->selectRaw('SUM(power_estimated_utility_bills.amount)');

        $reports = DB::table('power_saved_reports')->where('scope', 'owner')
            ->where('start_date', '>=', $start)->where('end_date', '<=', $end)
            ->select('power_saved_reports.*')->selectSub($linkedEstimates, 'linked_estimated_billing_total')
            ->orderByDesc('approved_at')->orderByDesc('updated_at')->orderByDesc('id')->get();

        // Legacy reports can overlap. Use the most recent approved report where
        // one exists, and avoid adding a second snapshot covering the same dates.
        $periods = collect();
        foreach ($reports as $report) {
            if (!$periods->contains(fn ($saved) => $saved->start_date <= $report->end_date && $saved->end_date >= $report->start_date)) {
                $periods->push($report);
            }
        }

        return $periods->sortBy('start_date');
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
        return self::vendingByUnit(self::transactions($start, $end, 'all_apartments'), self::UNITS);
    }

    public static function apartmentsWithoutVendingByMonth(Collection $transactions, Collection $estimatedBills, string $start, string $end): array
    {
        $covered = [];
        foreach ($transactions as $transaction) {
            $account = self::vendingUnit($transaction, self::UNITS);
            if (isset(self::UNITS[$account])) {
                $covered[substr($transaction->token_date, 0, 7)][$account] = true;
            }
        }
        foreach ($estimatedBills as $bill) {
            $account = self::normalized($bill->unit);
            if (isset(self::UNITS[$account])) {
                $covered[substr($bill->bill_date, 0, 7)][$account] = true;
            }
        }

        $months = [];
        $lastMonth = CarbonImmutable::parse($end)->startOfMonth();
        for ($month = CarbonImmutable::parse($start)->startOfMonth(); $month <= $lastMonth; $month = $month->addMonth()) {
            $months[] = [
                'label' => $month->format('F Y'),
                'start' => max($start, $month->toDateString()),
                'end' => min($end, $month->endOfMonth()->toDateString()),
                'apartments' => array_diff_key(self::UNITS, $covered[$month->format('Y-m')] ?? []),
            ];
        }

        return $months;
    }

    public static function vendingByCommercialUnit(string $start, string $end): Collection
    {
        $transactions = self::whereUnitLabels(self::transactions($start, $end), array_keys(self::COMMERCIAL_UNITS));

        return self::vendingByUnit($transactions, self::COMMERCIAL_UNITS);
    }

    private static function vendingByUnit(Builder $transactions, array $units): Collection
    {
        return $transactions
            ->selectRaw('account, external_label, COUNT(*) AS transactions, SUM(amount) AS amount, SUM(cost) AS cost, SUM(kwh) AS kwh')
            ->groupBy('account', 'external_label')
            ->get()
            ->groupBy(static fn ($row) => self::vendingUnit($row, $units))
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

    private static function vendingUnit(object $transaction, array $units): string
    {
        $account = self::normalized($transaction->account);

        return isset($units[$account]) ? $account : self::normalized($transaction->external_label);
    }

    public static function recentUnitTransactions(string $unit, string $end, int $limit): Collection
    {
        $query = DB::table('power_transactions')->where('token_date', '<=', $end.' 23:59:59');

        return self::whereUnitLabels($query, $unit === 'C2FLOOR1' ? [$unit, 'C2FLOOOR1'] : [$unit])
            ->orderByDesc('token_date')->orderByDesc('id')->limit($limit)
            ->get(['token_date', 'meter_number', 'amount', 'kwh']);
    }

    public static function transactions($start, $end, $scope = 'owner', $unit = null)
    {
        $query = DB::table('power_transactions')->where('token_date','>=',$start.' 00:00:00')->where('token_date','<=',$end.' 23:59:59');
        if ($scope === 'apartment') {
            $unit = self::normalized($unit);
            if (!array_key_exists($unit, self::UNITS)) abort(422, 'Select an apartment.');
            self::whereUnitLabels($query, $unit === 'C2FLOOR1' ? [$unit, 'C2FLOOOR1'] : [$unit]);
        } elseif ($scope === 'all_apartments') {
            self::whereUnitLabels($query, [...array_keys(self::UNITS), 'C2FLOOOR1']);
        }
        return $query;
    }

    private static function whereUnitLabels(Builder $query, array $labels): Builder
    {
        return $query->where(function (Builder $query) use ($labels) {
            $query->whereIn(DB::raw('UPPER(TRIM(external_label))'), $labels)
                  ->orWhereIn(DB::raw('UPPER(TRIM(account))'), $labels);
        });
    }
}
