<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ApartmentMiscellaneousExpenses
{
    public static function forReport(string $scope, $unit, string $start, string $end, bool $pendingOnly = false, ?int $reportId = null): Collection
    {
        if ($scope !== 'apartment') return collect();

        $query = self::query($unit, $start, $end);
        if ($pendingOnly) {
            UtilityReportEntries::pending($query, $scope, 'apartment-expense', $reportId);
        }

        return $query->orderBy('expense_date')->orderBy('id')
            ->get(['id', 'expense_date', 'description', 'amount']);
    }

    public static function deleteForReport($report): int
    {
        if ($report->scope !== 'apartment' || !isset(UtilityStats::UNITS[UtilityStats::normalized($report->unit)])) return 0;

        return self::query($report->unit, $report->start_date, $report->end_date)->delete();
    }

    private static function query($unit, string $start, string $end)
    {
        return DB::table('apartment_miscellaneous_expenses')
            ->where('apartment_key', UtilityStats::normalized($unit))
            ->whereBetween('expense_date', [$start, $end]);
    }
}
