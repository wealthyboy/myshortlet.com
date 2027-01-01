<?php
namespace App\Console\Commands;
use App\Models\ApartmentBill;
use App\Support\ApartmentBillReports;
use Illuminate\Console\Command;
class SyncApartmentBillReports extends Command
{
    protected $signature = 'bills:sync-reports';
    protected $description = 'Link saved NGN apartment bills to the existing report ledgers, without duplicates';
    public function handle() {
        $count=0; $skipped=0;
        ApartmentBill::orderBy('id')->chunkById(100, function ($bills) use (&$count,&$skipped) {
            foreach ($bills as $bill) {
                if (ApartmentBillReports::sync($bill)) $count++;
                else { $skipped++; $this->warn($bill->reference.' skipped: currency, apartment mapping or migration requires attention.'); }
            }
        });
        $this->info("Linked {$count} bills; skipped {$skipped}. Existing saved report PDFs are unchanged.");
        return $skipped ? 1 : 0;
    }
}
