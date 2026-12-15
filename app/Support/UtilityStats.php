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
        return $value === null ? '—' : rtrim(rtrim(number_format($value, 4), '0'), '.');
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
        $firstMonth = $from->startOfMonth();
        $start = $from->toDateString();
        $end = $through->toDateString();
        $savedMonths = self::savedOwnerPeriods($start, $end);
        $vending = self::transactions($start, $end)
            ->selectRaw('SUBSTR(token_date, 1, 7) AS month, COUNT(*) AS transactions, SUM(amount) AS vended, SUM(cost) AS cost')
            ->groupBy('month')->get()->keyBy('month');
        $estimates = self::monthlyAmounts('estimated-electricity-bill', 'power_estimated_utility_bills', 'bill_date', 'amount', $start, $end);
        $bills = self::monthlyAmounts('electricity-bill', 'power_utility_bills', 'bill_date', 'amount', $start, $end);
        $diesel = self::monthlyAmounts('diesel', 'power_diesel_purchases', 'purchase_date', 'total_cost', $start, $end);
        $misc = self::monthlyAmounts('miscellaneous', 'power_miscellaneous_expenses', 'expense_date', 'amount', $start, $end);

        $months = [];
        for ($month = $firstMonth; $month <= $through; $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $period = max($start, $month->toDateString()).':'.min($end, $month->endOfMonth()->toDateString());
            $saved = $savedMonths->get($period);
            $vended = round($saved->electricity_vended ?? $vending[$key]->vended ?? 0, 2);
            $estimate = $saved
                ? ($saved->estimated_billing_total ?? $saved->linked_estimated_billing_total ?? 0)
                : ($estimates[$key] ?? 0);
            $revenue = round($vended + $estimate, 2);
            $bill = round($saved->bill_total ?? $bills[$key] ?? 0, 2);
            $dieselCost = round($saved->diesel_total ?? $diesel[$key] ?? 0, 2);
            $miscCost = round($saved->misc_total ?? $misc[$key] ?? 0, 2);
            $expenses = round($bill + $dieselCost + $miscCost, 2);
            $months[] = [
                'month' => $key,
                'transactions' => (int) ($saved->transaction_count ?? $vending[$key]->transactions ?? 0),
                'vended' => $vended,
                'cost' => round($saved->electricity_cost ?? $vending[$key]->cost ?? 0, 2),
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

        return compact('start', 'end', 'months', 'totals') + ['uses_owner_reports' => true];
    }

    private static function savedOwnerPeriods(string $start, string $end): Collection
    {
        $linkedEstimates = UtilityReportEntries::linkedEstimates()
            ->whereColumn('power_report_entries.report_id', 'power_saved_reports.id')
            ->selectRaw('SUM(power_estimated_utility_bills.amount)');

        // For identical periods on legacy reports, prefer the approved snapshot,
        // then the most recently generated report.
        return DB::table('power_saved_reports')->where('scope', 'owner')
            ->where('start_date', '>=', $start)->where('end_date', '<=', $end)
            ->select('power_saved_reports.*')->selectSub($linkedEstimates, 'linked_estimated_billing_total')
            ->orderBy('approved_at')->orderBy('updated_at')->orderBy('id')
            ->get()->keyBy(fn ($report) => $report->start_date.':'.$report->end_date);
    }

    private static function monthlyAmounts(string $kind, string $table, string $date, string $amount, string $start, string $end): Collection
    {
        // A removed report leaves its entries in history with a null report ID.
        return DB::table($table)->whereBetween($date, [$start, $end])
            ->whereNotExists(function (Builder $links) use ($kind, $table) {
                $links->selectRaw('1')->from('power_report_entries')
                    ->where('scope', 'owner')->where('kind', $kind)
                    ->whereColumn('entry_id', $table.'.id')->whereNull('report_id');
            })
            ->selectRaw("SUBSTR({$date}, 1, 7) AS month, SUM({$amount}) AS total")
            ->groupBy('month')->pluck('total', 'month');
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

    public static function apartmentsWithoutVendingByMonth(Collection $transactions, string $start, string $end): array
    {
        $vended = [];
        foreach ($transactions as $transaction) {
            $account = self::vendingUnit($transaction, self::UNITS);
            if (isset(self::UNITS[$account])) {
                $vended[substr($transaction->token_date, 0, 7)][$account] = true;
            }
        }

        $months = [];
        $lastMonth = CarbonImmutable::parse($end)->startOfMonth();
        for ($month = CarbonImmutable::parse($start)->startOfMonth(); $month <= $lastMonth; $month = $month->addMonth()) {
            $months[] = [
                'label' => $month->format('F Y'),
                'start' => max($start, $month->toDateString()),
                'end' => min($end, $month->endOfMonth()->toDateString()),
                'apartments' => array_diff_key(self::UNITS, $vended[$month->format('Y-m')] ?? []),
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
