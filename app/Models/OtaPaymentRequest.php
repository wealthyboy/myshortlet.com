<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtaPaymentRequest extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['authorization_url', 'email'];

    public function isExpediaCollect(): bool
    {
        return $this->collection_type === 'expedia';
    }
    protected $casts = ['expires_at' => 'datetime', 'paid_at' => 'datetime', 'amount_minor' => 'integer'];
}
