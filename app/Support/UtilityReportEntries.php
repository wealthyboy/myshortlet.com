<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

class UtilityReportEntries
{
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
