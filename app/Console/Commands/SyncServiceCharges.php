<?php

namespace App\Console\Commands;

use App\Services\PowerStats\ServiceChargeImporter;
use Illuminate\Console\Command;
use RuntimeException;

class SyncServiceCharges extends Command
{
    protected $signature = 'service-charge:sync {--scheduled}';
    protected $description = 'Import all Service Charge transactions from the configured vendor';

    public function handle(ServiceChargeImporter $importer)
    {
        try {
            $this->info($importer->import($this->option('scheduled') ? 'scheduled' : 'manual').' Service Charge transactions processed.');
            return 0;
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());
            return 1;
        }
    }
}
