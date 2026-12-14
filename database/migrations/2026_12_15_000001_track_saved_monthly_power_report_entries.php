<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('power_report_entries')) {
            Schema::create('power_report_entries', function (Blueprint $table) {
                $table->string('scope', 30);
                $table->string('kind', 30);
                $table->unsignedBigInteger('entry_id');
                $table->foreignId('report_id')->nullable()->constrained('power_saved_reports')->nullOnDelete();
                $table->primary(['scope', 'kind', 'entry_id']);
            });
        }

        DB::transaction(fn () => $this->linkHistoricalEntries());
    }

    private function linkHistoricalEntries(): void
    {
        // Older PDFs lack entry IDs. Match entries that existed when a report
        // for their dates and scope was generated.
        foreach ([
            'electricity-bill' => ['power_utility_bills', 'bill_date', ['owner'], null],
            'estimated-electricity-bill' => ['power_estimated_utility_bills', 'bill_date', ['owner', 'all_apartments', 'apartment'], 'unit'],
            'diesel' => ['power_diesel_purchases', 'purchase_date', ['owner'], null],
            'miscellaneous' => ['power_miscellaneous_expenses', 'expense_date', ['owner'], null],
            'apartment-expense' => ['apartment_miscellaneous_expenses', 'expense_date', ['apartment'], 'apartment_key'],
        ] as $kind => [$table, $date, $scopes, $unit]) {
            $entries = DB::table($table.' as expense_entry')
                ->join('power_saved_reports as saved_report', function ($join) use ($date) {
                    $join->on('expense_entry.'.$date, '>=', 'saved_report.start_date')
                        ->on('expense_entry.'.$date, '<=', 'saved_report.end_date')
                        ->on('expense_entry.created_at', '<=', 'saved_report.created_at');
                })
                ->whereIn('saved_report.scope', $scopes);

            if ($unit !== null) {
                $entries->where(function ($query) use ($unit) {
                    $query->where('saved_report.scope', '<>', 'apartment')
                        ->orWhereRaw("expense_entry.{$unit} = CASE WHEN UPPER(TRIM(saved_report.unit)) = 'C2FLOOOR1' THEN 'C2FLOOR1' ELSE UPPER(TRIM(saved_report.unit)) END");
                });
            }

            $entries->selectRaw('saved_report.scope, ? AS kind, expense_entry.id AS entry_id, MIN(saved_report.id) AS report_id', [$kind])
                ->groupBy('saved_report.scope', 'expense_entry.id')
                ->orderBy('expense_entry.id')->orderBy('saved_report.scope')
                ->chunk(200, function ($rows) {
                    DB::table('power_report_entries')->insertOrIgnore($rows->map(fn ($row) => (array) $row)->all());
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('power_report_entries');
    }
};
