<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Las tablas nuevas se crean con un SQL aparte. Mientras no existan, la API sigue
 * funcionando como antes y las rutas nuevas responden 503 (el admin ya lo maneja).
 */
class AdminTables
{
    /** @var array<string, bool> */
    private static array $known = [];

    public static function has(string $table): bool
    {
        if (! array_key_exists($table, self::$known)) {
            try {
                self::$known[$table] = Schema::hasTable($table);
            } catch (Throwable) {
                self::$known[$table] = false;
            }
        }

        return self::$known[$table];
    }

    public static function extraLinksReady(): bool
    {
        return self::has('extra_extra') && self::has('extra_hidden_products');
    }

    /**
     * Relaciones de un extra que se pueden cargar sin romper si faltan las tablas.
     *
     * @return list<string>
     */
    public static function extraRelations(string $prefix = ''): array
    {
        if (! self::extraLinksReady()) {
            return [];
        }

        return [$prefix.'children', $prefix.'hiddenProducts'];
    }

    public static function missing(string $what): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'message' => 'Falta crear las tablas de '.$what.'. Ejecuta database/sql/2026_12_09_admin_link_tables.sql en la base de datos.',
        ], 503);
    }
}
