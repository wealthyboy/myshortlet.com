<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ApartmentMiscellaneousExpenses
{
    public static function forReport(string $scope, $unit, string $start, string $end): Collection
    {
        if ($scope !== 'apartment') return collect();

        return DB::table('apartment_miscellaneous_expenses')
            ->where('apartment_key', UtilityStats::normalized($unit))
            ->whereBetween('expense_date', [$start, $end])
            ->orderBy('expense_date')->orderBy('id')
            ->get(['expense_date', 'description', 'amount']);
    }
}
