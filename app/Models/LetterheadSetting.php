<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LetterheadSetting extends Model
{
    protected $guarded = ['id'];

    public static function current()
    {
        return static::find(1) ?: new static([
            'company_name' => 'Avenue Montaigne', 'top_mm' => 52, 'bottom_mm' => 32, 'side_mm' => 17,
        ]);
    }

    public function branding()
    {
        return $this->only([
            'company_name', 'address', 'email', 'phone', 'signer_name', 'signer_title',
            'letterhead_path', 'signature_path', 'stamp_path', 'top_mm', 'bottom_mm', 'side_mm',
        ]);
    }
}
