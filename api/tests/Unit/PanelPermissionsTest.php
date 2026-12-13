<?php

namespace Tests\Unit;

use App\Models\Permission;
use App\Models\UserRole;
use App\Support\PanelPermissions;
use Tests\TestCase;

class PanelPermissionsTest extends TestCase
{
    public function test_saved_role_permissions_win_over_the_old_column(): void
    {
        $role = $this->role('cajero', ['orders', 'payments'], '["orders","payments","logs","users"]');

        $this->assertSame(['orders', 'payments'], PanelPermissions::forRole($role));
    }

    public function test_admin_only_gets_what_is_checked(): void
    {
        $role = $this->role('admin', ['dashboard', 'orders', 'manage_products'], 'all');

        $this->assertSame(['dashboard', 'orders'], PanelPermissions::forRole($role));
    }

    public function test_admin_and_verificador_never_get_the_access_section(): void
    {
        foreach (['admin', 'Verificador'] as $name) {
            $role = $this->role($name, ['orders', 'users', 'permissions', 'user_roles']);

            $this->assertSame(['orders'], PanelPermissions::forRole($role));
        }
    }

    public function test_superadmin_always_gets_everything(): void
    {
        $this->assertSame(PanelPermissions::SECTIONS, PanelPermissions::forRole($this->role('superadmin', ['orders'])));
    }

    public function test_old_column_and_legacy_slugs_are_the_fallback(): void
    {
        $this->assertSame(['orders', 'payments'], PanelPermissions::forRole($this->role('cajero', [], 'payments, orders')));
        $this->assertSame(['payments'], PanelPermissions::forRole($this->role('cajero', ['verify_payments'])));
        $this->assertSame([], PanelPermissions::forRole(null));
    }

    /**
     * @param  list<string>  $slugs
     */
    private function role(string $name, array $slugs, ?string $column = null): UserRole
    {
        $role = new UserRole(['role_name' => $name, 'permissions' => $column]);
        $role->setRelation('rolePermissions', collect($slugs)->map(
            fn (string $slug) => new Permission(['name' => $slug, 'slug' => $slug])
        ));

        return $role;
    }
}
