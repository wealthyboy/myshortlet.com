<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceChargeTransaction extends Model
{
    protected $casts = ['credit' => 'decimal:2', 'debit' => 'decimal:2', 'balance' => 'decimal:2', 'raw_record' => 'array'];

    public function getCategoryAttribute(): string
    {
        if ((float) $this->credit > 0 && (float) $this->debit == 0.0) {
            return 'Payment';
        }
        if (preg_match('/monthly\s+power\s+fixed\s+charge/i', $this->description)) {
            return 'Monthly Power Fixed Charge';
        }
        if (preg_match('/quarterly\s+service\s+charge/i', $this->description)) {
            return 'Quarterly Service Charge';
        }
        if (preg_match('/service\s+charge/i', $this->description)) {
            return 'Service Charge';
        }
        return (float) $this->credit > 0 ? 'Payment' : 'Other';
    }
}
