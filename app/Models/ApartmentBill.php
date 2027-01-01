<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApartmentBill extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'items' => 'array', 'starts_on' => 'date', 'ends_on' => 'date',
        'sent_at' => 'datetime', 'total_minor' => 'integer',
    ];

    public function apartment()
    {
        return $this->belongsTo(Apartment::class)->withTrashed();
    }

    public function getReferenceAttribute()
    {
        return 'AVM-BILL-'.str_pad($this->id, 6, '0', STR_PAD_LEFT);
    }

    public function getTitleAttribute()
    {
        return $this->charge_type === 'estimated_billing' ? 'Electricity Charge' : 'Service Charge';
    }

    public function deliveryEmail()
    {
        return $this->recipient_email ?: optional($this->apartment)->owner_email;
    }
}
