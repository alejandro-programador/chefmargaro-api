<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\UserRole;
use App\Services\PanelAccessService;
use App\Services\PanelActor;
use App\Support\PanelPermissions;
use Closure;
use Illuminate\Http\Request;

/**
 * Cuentas, roles y permisos del panel. Leer exige una sesión real; escribir, ser superadmin.
 * Un rol con la sección "users" puede manejar cuentas, pero no las de superadmin o admin.
 */
class PanelAccounts
{
    private const PRIVILEGED = ['superadmin', 'admin', 'administrator'];

    public function __construct(private readonly PanelActor $actor, private readonly PanelAccessService $access)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $user = $this->actor->user($request) ?? abort(401, 'Vuelve a iniciar sesión.');
        if ($request->isMethodSafe() || $this->access->isSuperAdmin($user)) {
            return $next($request);
        }

        $managesUsers = $request->routeIs('users.*')
            && in_array('users', PanelPermissions::forRole($user->role), true);
        abort_unless($managesUsers, 403, 'Solo el superadmin puede hacer este cambio.');

        $target = $request->route('user');
        $target = $target === null || $target instanceof User ? $target : User::with('role')->find($target);
        $role = $request->filled('role_id') ? UserRole::find($request->input('role_id')) : null;
        $names = [$target?->role?->role_name, $target?->user_type, $role?->role_name, $request->input('user_type')];
        foreach ($names as $name) {
            abort_if(
                is_string($name) && in_array(strtolower(trim($name)), self::PRIVILEGED, true),
                403,
                'Solo el superadmin maneja las cuentas de superadmin y admin.'
            );
        }

        return $next($request);
    }
}
