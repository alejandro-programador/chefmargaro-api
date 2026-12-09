<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Producto de una familia de bebida que el extra no muestra en la web (ej. VASO NESTEA).
 */
class ExtraHiddenProduct extends Model
{
    protected $table = 'extra_hidden_products';

    protected $fillable = [
        'extra_id',
        'xetux_product_id',
    ];

    protected function casts(): array
    {
        return [
            'extra_id' => 'integer',
            'xetux_product_id' => 'integer',
        ];
    }
}
