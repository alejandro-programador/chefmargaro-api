<?php

namespace App\Services;

use App\Models\PanelAccessRequest;
use App\Models\PanelActiveSession;
use App\Models\User;
use App\Support\Delivery\DeliveryTables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Quién hace la petición, según el token del login. No confía en los datos que manda el navegador
 * (X-User-Id, X-Actor-Role): cualquiera los puede escribir.
 */
class PanelActor
{
    private const DAYS = 30;

    public function __construct(private readonly PanelAccessService $access)
    {
    }

    /** El token del superadmin no pasa por autorizaciones: se guarda aquí, cifrado en una sola vía. */
    public static function remember(User $user, string $token): void
    {
        DeliveryTables::ensure();
        DB::table('panel_tokens')->where('expires_at', '<', now())->delete();
        DB::table('panel_tokens')->insert([
            'user_id' => $user->user_id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::DAYS),
            'created_at' => now(),
        ]);
    }

    public function user(Request $request): ?User
    {
        $token = (string) $request->bearerToken();
        if ($token === '') {
            return null;
        }

        DeliveryTables::ensure();
        $userId = DB::table('panel_tokens')
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->value('user_id');
        if ($userId) {
            $user = User::with('role')->find($userId);

            return $this->access->isSuperAdmin($user) ? $user : null;
        }

        if (! $this->access->tablesReady()) {
            return null;
        }
        // Las demás cuentas usan la sesión que autorizó el superadmin; en pausa o revocada no vale.
        $session = PanelActiveSession::query()->where('session_token', $token)->first();
        $approved = $session && PanelAccessRequest::query()
            ->where('id', $session->request_id)
            ->where('status', 'approved')
            ->exists();

        return $approved ? User::with('role')->find($session->user_id) : null;
    }
}
