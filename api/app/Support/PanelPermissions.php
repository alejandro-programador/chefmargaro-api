<?php

namespace App\Support;

use App\Models\UserRole;

/**
 * Secciones del panel administrativo que puede ver un rol.
 *
 * Lo que se marca en la pantalla "Roles" se guarda en role_permission y es lo que manda.
 * La columna user_roles.permissions solo se usa si el rol no tiene nada en esa tabla.
 */
final class PanelPermissions
{
    /** Secciones del menú del panel. */
    public const SECTIONS = [
        'dashboard',
        'orders',
        'payments',
        'branches',
        'logs',
        'extras',
        'customers',
        'combos',
        'xetux_settings',
        'users',
        'permissions',
        'roles',
        'user_roles',
    ];

    /** Sección "Accesos": admin y verificador nunca la ven, aunque se les marque. */
    public const ACCESS_SECTIONS = ['users', 'permissions', 'roles', 'user_roles'];

    private const ROLES_WITHOUT_ACCESS = ['admin', 'administrator', 'verificador', 'verifier'];

    /** Permisos antiguos que no son secciones del menú. */
    private const LEGACY = [
        'verify_payments' => ['payments'],
        'manage_orders' => ['orders', 'dashboard'],
        'manage_products' => ['extras', 'combos', 'customers'],
        'manage_users' => ['users', 'user_roles'],
        'view_reports' => ['logs', 'dashboard'],
    ];

    /**
     * @return list<string>
     */
    public static function forRole(?UserRole $role): array
    {
        if (! $role) {
            return [];
        }

        $roleName = strtolower(trim((string) $role->role_name));
        if ($roleName === 'superadmin') {
            return self::SECTIONS;
        }

        $slugs = $role->rolePermissions->pluck('slug')->filter()->all();
        if ($slugs === []) {
            $slugs = self::fromColumn($role->permissions);
        }
        $slugs = array_map(static fn ($slug) => strtolower(trim((string) $slug)), $slugs);

        if (array_intersect(['all', '*'], $slugs) !== []) {
            $sections = self::SECTIONS;
        } else {
            $sections = array_intersect(self::SECTIONS, $slugs);

            // Los permisos antiguos solo cuentan si el rol no tiene ninguna sección marcada.
            // Si no, "Gestionar Productos" volvería a mostrar Extras después de desmarcarla.
            if ($sections === []) {
                foreach ($slugs as $slug) {
                    $sections = array_merge($sections, self::LEGACY[$slug] ?? []);
                }
            }
        }

        if (in_array($roleName, self::ROLES_WITHOUT_ACCESS, true)) {
            $sections = array_diff($sections, self::ACCESS_SECTIONS);
        }

        return array_values(array_unique($sections));
    }

    /**
     * La columna puede traer JSON, una lista separada por comas o "all".
     *
     * @return array<int, mixed>
     */
    private static function fromColumn(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_filter($decoded, 'is_string') : explode(',', $raw);
    }
}
