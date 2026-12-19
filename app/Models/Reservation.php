<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Reservation extends Model
{
    use HasFactory, SoftDeletes;

    protected $dates = ['checkin', 'checkout'];

    protected $casts = [
        'checkin' => 'datetime:Y-m-d',
        'checkout' => 'datetime:Y-m-d',
        'rate' => 'float',
        'pricing_snapshot' => 'array',

    ];

    protected $fillable = [
        'user_reservation_id',
        'apartment_id',
        'quantity',
        'price',
        'property_id',
        'description',
        'checkin',
        'checkout',
        'currency',
        'currency_code',
        'rate',
        'pricing_snapshot',
        'length_of_stay'
    ];

    protected $appends = [
        'checkin_date',
        'checkout_date'
    ];


    public function user_reservation()
    {
        return $this->belongsTo(UserReservation::class);
    }

    public function scopeOccupiesInventory(Builder $query): Builder
    {
        return $query->whereHas('user_reservation', function (Builder $header) {
            $header->where(function (Builder $status) {
                $status->whereNull('status')->orWhereRaw('LOWER(status) NOT IN (?, ?)', ['cancelled', 'canceled']);
            })->where(function (Builder $cancelled) {
                $cancelled->whereNull('is_cancelled')->orWhere('is_cancelled', false);
            });
        });
    }



    public function apartment()
    {
        return $this->belongsTo(Apartment::class);
    }

    public function property()
    {
        return $this->belongsTo(Property::class);
    }


    public function attribute()
    {
        return $this->belongsTo(Attribute::class, 'apartment_id');
    }

    public function extras()
    {
        return $this->hasMany(Extra::class);
    }


    public function getCheckinDateAttribute()
    {
        return optional($this->checkin)->isoFormat('dddd, MMMM Do YYYY');
    }

    public function getCheckoutDateAttribute()
    {
        return optional($this->checkout)->isoFormat('dddd, MMMM Do YYYY');
    }
}
