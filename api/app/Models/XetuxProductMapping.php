<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class XetuxProductMapping extends Model
{
    protected $fillable = [
        'type',
        'logical_key',
        'xetux_product_name',
        'label',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }
}
