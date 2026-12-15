<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class UtilityReportEntries
{
    public static function linkedEstimates(): Builder
    {
        return DB::table('power_report_entries')
            ->join('power_estimated_utility_bills', 'power_estimated_utility_bills.id', '=', 'power_report_entries.entry_id')
            ->where('power_report_entries.kind', 'estimated-electricity-bill');
    }

    public static function pending(Builder $entries, string $scope, string $kind, ?int $reportId = null): Builder
    {
        return $entries->whereNotExists(function (Builder $query) use ($entries, $scope, $kind, $reportId) {
            $query->selectRaw('1')->from('power_report_entries')
                ->where('scope', $scope)->where('kind', $kind)
                ->whereColumn('entry_id', $entries->from.'.id');

            if ($reportId !== null) {
                $query->where(fn (Builder $linked) => $linked->whereNull('report_id')->orWhere('report_id', '<>', $reportId));
            }
        });
    }
}
