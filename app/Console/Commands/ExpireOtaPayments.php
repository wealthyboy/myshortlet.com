<?php
namespace App\Console\Commands;

use App\Models\OtaPaymentRequest;
use Illuminate\Console\Command;

class ExpireOtaPayments extends Command
{
    protected $signature = 'ota-payments:expire';
    protected $description = 'Expire unpaid OTA payment requests without changing reservations or inventory';

    public function handle()
    {
        $count = OtaPaymentRequest::where('status', 'pending')->where('expires_at', '<=', now())->update(['status' => 'expired']);
        $this->info("Expired {$count} OTA payment requests.");
        return 0;
    }
}
