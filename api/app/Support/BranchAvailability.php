<?php

namespace App\Support;

/**
 * Sedes habilitadas para pedir. ENABLED_BRANCHES en el .env: nombres separados por coma
 * (ej. "Valencia"). Vacío = todas. Las demás siguen existiendo; solo no reciben pedidos.
 */
class BranchAvailability
{
    public static function isEnabled(?string $name, ?string $list = null): bool
    {
        $list ??= (string) config('app.enabled_branches', '');
        $enabled = array_filter(array_map(fn ($item) => mb_strtolower(trim($item)), explode(',', $list)));

        return $enabled === [] || in_array(mb_strtolower(trim((string) $name)), $enabled, true);
    }
}
