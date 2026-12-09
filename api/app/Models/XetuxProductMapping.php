<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Clave lógica del pedido web → nombre del producto o categoría en Xetux
 * (pantalla Configuración Xetux del admin).
 */
class XetuxProductMapping extends Model
{
    public const TYPES = ['sauce', 'roll_protein', 'roll_category'];

    protected $table = 'xetux_product_mappings';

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
