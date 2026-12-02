<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Services\PowerStats\PowerImporter;
class SyncPowerStats extends Command
{
    protected $signature = 'power-stats:sync';
    protected $description = 'Synchronize electricity vending transactions';
    public function handle(PowerImporter $importer)
    {
        try { $importer->import('scheduled'); $this->info('Power synchronization completed.'); return 0; }
        catch (\Throwable $e) { $this->error($e->getMessage()); return 1; }
    }
}
