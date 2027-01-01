<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfficialLetter extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['date' => 'date', 'branding' => 'array', 'show_signature' => 'boolean', 'show_stamp' => 'boolean'];

    public function getReferenceAttribute()
    {
        return 'AVM-LETTER-'.str_pad($this->id, 6, '0', STR_PAD_LEFT);
    }
}
