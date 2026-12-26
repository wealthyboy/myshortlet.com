<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtaPaymentRequest extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['authorization_url', 'email'];
    protected $casts = ['expires_at' => 'datetime', 'paid_at' => 'datetime', 'amount_minor' => 'integer'];
}
