<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrintLayout extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'elements' => 'array',
        'is_active' => 'boolean',
        'page_width' => 'float',
        'page_height' => 'float',
        'margin_top' => 'float',
        'margin_right' => 'float',
        'margin_bottom' => 'float',
        'margin_left' => 'float',
    ];

    public static function activeFor(string $docType): ?self
    {
        return static::where('doc_type', $docType)
            ->where('is_active', true)
            ->latest('id')
            ->first();
    }
}
