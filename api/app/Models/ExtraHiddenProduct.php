<?php

namespace App\Models;

use App\Support\AdminTables;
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

    /**
     * Productos Xetux ocultos en cualquier extra de bebida. También se ocultan en las bebidas
     * incluidas de los combos: si se acabó un sabor, no se ofrece en ningún lado de la web.
     *
     * @return list<int>
     */
    public static function allHiddenIds(): array
    {
        if (! AdminTables::has('extra_hidden_products')) {
            return [];
        }

        return static::query()->pluck('xetux_product_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
