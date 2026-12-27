<?php

namespace App\Services;

use App\Http\Resources\Api\V1\UserResource;
use App\Models\PanelAccessRequest;
use App\Models\PanelActiveSession;
use App\Models\User;
use App\Support\AdminTables;
use App\Support\PanelPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PanelAccessService
{
    public const MSG_WAIT = 'Tu acceso está pendiente. El superadmin debe autorizar este dispositivo; esta pantalla entra sola cuando lo haga.';

    public const MSG_REJECTED = 'El superadmin no autorizó este dispositivo.';

    public const MSG_KICKED = 'Esta cuenta se abrió en otro dispositivo. Tu sesión se cerró.';

    public const MSG_REVOKED = 'El superadmin revocó el acceso de este dispositivo. Tu sesión se cerró.';

    public const MSG_PAUSED = 'Tu acceso está en pausa. Vuelve a funcionar cuando el superadmin lo reactive.';

    public function tablesReady(): bool
    {
        return AdminTables::has('panel_access_requests') && AdminTables::has('panel_active_sessions');
    }

    public function isSuperAdmin(?User $user): bool
    {
        $role = strtolower(trim((string) ($user?->role?->role_name ?? $user?->user_type ?? '')));

        return $role === 'superadmin';
    }

    public function findUserByCredentials(string $email, string $password): ?User
    {
        $user = User::with('role.rolePermissions')->where('email', $email)->first();
        if (! $user || ! Hash::check($password, $user->password ?? $user->password_hash)) {
            return null;
        }

        return $user;
    }

    public function superAdminFromRequest(Request $request): ?User
    {
        $userId = (int) ($request->header('X-User-Id') ?: $request->input('actor_user_id') ?: 0);
        if ($userId <= 0) {
            return null;
        }

        $user = User::with('role')->find($userId);

        return $this->isSuperAdmin($user) ? $user : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function sessionPayload(User $user, string $token): array
    {
        $user->last_login = now();
        $user->save();

        return [
            'token' => $token,
            'user' => new UserResource($user->load('role', 'branch')),
            'permissions' => PanelPermissions::forRole($user->role),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function startLogin(User $user, string $deviceId, string $deviceLabel): array
    {
        if ($this->isSuperAdmin($user)) {
            $token = Str::random(60);
            try {
                PanelActor::remember($user, $token);
            } catch (\Throwable $e) {
                // Sin esto el superadmin entra igual; solo Zonas de delivery le pedirá volver a entrar.
                report($e);
            }

            return [
                'access' => 'granted',
                'data' => $this->sessionPayload($user, $token),
            ];
        }

        PanelAccessRequest::query()
            ->where('user_id', $user->user_id)
            ->where('status', 'pending')
            ->update([
                'status' => 'cancelled',
                'updated_at' => now(),
            ]);

        $request = PanelAccessRequest::query()->create([
            'user_id' => $user->user_id,
            'device_id' => $deviceId,
            'device_label' => $deviceLabel !== '' ? $deviceLabel : 'Dispositivo',
            'wait_token' => Str::random(60),
            'status' => 'pending',
        ]);

        FirebasePanelAccessNotifier::notifyRequest((int) $request->id, 'pending', (int) $user->user_id);

        return [
            'access' => 'pending',
            'request_id' => (int) $request->id,
            'wait_token' => $request->wait_token,
            'message' => self::MSG_WAIT,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function waitStatus(string $waitToken): array
    {
        $row = PanelAccessRequest::query()->where('wait_token', $waitToken)->first();
        if (! $row) {
            return ['access' => 'missing', 'message' => 'La solicitud de acceso ya no existe.'];
        }

        if ($row->status === 'pending') {
            return [
                'access' => 'pending',
                'request_id' => (int) $row->id,
                'message' => self::MSG_WAIT,
            ];
        }

        if ($row->status === 'rejected' || $row->status === 'cancelled') {
            return [
                'access' => 'rejected',
                'request_id' => (int) $row->id,
                'message' => self::MSG_REJECTED,
            ];
        }

        if ($row->status !== 'approved' || ! $row->session_token) {
            return [
                'access' => 'rejected',
                'message' => self::MSG_REJECTED,
            ];
        }

        $user = User::with('role.rolePermissions', 'branch')->find($row->user_id);
        if (! $user) {
            return ['access' => 'rejected', 'message' => 'La cuenta ya no existe.'];
        }

        return [
            'access' => 'granted',
            'request_id' => (int) $row->id,
            'data' => [
                'token' => $row->session_token,
                'user' => new UserResource($user),
                'permissions' => PanelPermissions::forRole($user->role),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRequests(): array
    {
        return PanelAccessRequest::query()
            ->with(['user.role', 'user.branch'])
            ->whereIn('status', ['pending', 'approved', 'paused', 'revoked', 'rejected'])
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (PanelAccessRequest $row) {
                $user = $row->user;

                return [
                    'id' => (int) $row->id,
                    'user_id' => (int) $row->user_id,
                    'name' => $user?->name,
                    'email' => $user?->email,
                    'role' => $user?->role?->role_name ?? $user?->user_type,
                    'branch_name' => $user?->branch?->name,
                    'device_label' => $row->device_label,
                    'status' => $row->status,
                    'created_at' => optional($row->created_at)?->toIso8601String(),
                    'decided_at' => optional($row->decided_at)?->toIso8601String(),
                ];
            })
            ->all();
    }

    /**
     * @return array{ok: bool, message: string, status?: int}
     */
    public function decide(int $requestId, string $action, User $superAdmin): array
    {
        $row = PanelAccessRequest::query()->find($requestId);
        if (! $row) {
            return ['ok' => false, 'message' => 'Solicitud no encontrada.', 'status' => 404];
        }

        if ($row->status !== 'pending') {
            return ['ok' => false, 'message' => 'Esta solicitud ya fue respondida.', 'status' => 422];
        }

        $user = User::with('role')->find($row->user_id);
        if (! $user) {
            return ['ok' => false, 'message' => 'La cuenta ya no existe.', 'status' => 404];
        }

        if ($this->isSuperAdmin($user)) {
            return ['ok' => false, 'message' => 'El superadmin no necesita autorización.', 'status' => 422];
        }

        if ($action === 'rejected') {
            $row->status = 'rejected';
            $row->decided_by = $superAdmin->user_id;
            $row->decided_at = now();
            $row->save();
            FirebasePanelAccessNotifier::notifyRequest((int) $row->id, 'rejected', (int) $row->user_id);

            return ['ok' => true, 'message' => 'Acceso rechazado.'];
        }

        $sessionToken = Str::random(60);

        PanelAccessRequest::query()
            ->where('user_id', $row->user_id)
            ->whereIn('status', ['approved', 'paused'])
            ->where('id', '!=', $row->id)
            ->update([
                'status' => 'revoked',
                'updated_at' => now(),
            ]);

        $row->status = 'approved';
        $row->session_token = $sessionToken;
        $row->decided_by = $superAdmin->user_id;
        $row->decided_at = now();
        $row->save();

        PanelActiveSession::query()->updateOrCreate(
            ['user_id' => $row->user_id],
            [
                'request_id' => $row->id,
                'device_id' => $row->device_id,
                'session_token' => $sessionToken,
                'updated_at' => now(),
            ]
        );

        FirebasePanelAccessNotifier::notifyRequest((int) $row->id, 'approved', (int) $row->user_id);
        FirebasePanelAccessNotifier::notifySession((int) $row->user_id, $sessionToken, (string) $row->device_id);

        return ['ok' => true, 'message' => 'Acceso autorizado.'];
    }

    /**
     * Sobre un acceso ya autorizado: pausarlo, reactivarlo o revocarlo.
     *
     * @return array{ok: bool, message: string, status?: int}
     */
    public function manage(int $requestId, string $action, User $superAdmin): array
    {
        $row = PanelAccessRequest::query()->find($requestId);
        if (! $row) {
            return ['ok' => false, 'message' => 'Solicitud no encontrada.', 'status' => 404];
        }

        $allowedFrom = [
            'paused' => ['approved'],
            'resumed' => ['paused'],
            'revoked' => ['approved', 'paused'],
        ];
        if (! in_array($row->status, $allowedFrom[$action] ?? [], true)) {
            return ['ok' => false, 'message' => 'Ese acceso ya no está en un estado que permita este cambio.', 'status' => 422];
        }

        if ($action === 'paused') {
            $row->status = 'paused';
        } elseif ($action === 'resumed') {
            $row->status = 'approved';
            PanelActiveSession::query()->updateOrCreate(
                ['user_id' => $row->user_id],
                [
                    'request_id' => $row->id,
                    'device_id' => $row->device_id,
                    'session_token' => $row->session_token,
                    'updated_at' => now(),
                ]
            );
        } else {
            $row->status = 'revoked';
            PanelActiveSession::query()
                ->where('user_id', $row->user_id)
                ->where('request_id', $row->id)
                ->delete();
        }

        $row->decided_by = $superAdmin->user_id;
        $row->decided_at = now();
        $row->save();
        FirebasePanelAccessNotifier::notifyRequest((int) $row->id, $row->status, (int) $row->user_id);

        return ['ok' => true, 'message' => [
            'paused' => 'Acceso pausado.',
            'resumed' => 'Acceso reactivado.',
            'revoked' => 'Acceso revocado.',
        ][$action]];
    }

    /**
     * @return array<string, mixed>
     */
    public function sessionCheck(string $sessionToken, string $deviceId): array
    {
        $paused = PanelAccessRequest::query()->where('session_token', $sessionToken)->where('status', 'paused')->exists();
        if ($paused) {
            return ['access' => 'paused', 'message' => self::MSG_PAUSED];
        }

        $active = PanelActiveSession::query()->where('session_token', $sessionToken)->first();
        if ($active && hash_equals((string) $active->device_id, $deviceId)) {
            return ['access' => 'granted'];
        }

        $row = PanelAccessRequest::query()->where('session_token', $sessionToken)->first();
        // Sesiones abiertas antes de este control siguen válidas hasta el próximo login.
        if (! $active && ! $row) {
            return ['access' => 'granted'];
        }
        if ($row && $row->status === 'revoked') {
            return ['access' => 'revoked', 'message' => self::MSG_REVOKED];
        }
        if ($row && in_array($row->status, ['rejected', 'cancelled'], true)) {
            return ['access' => 'revoked', 'message' => self::MSG_KICKED];
        }

        if ($row && $row->status === 'approved') {
            $current = PanelActiveSession::query()->find($row->user_id);
            if (! $current || $current->session_token !== $sessionToken || $current->device_id !== $deviceId) {
                return ['access' => 'revoked', 'message' => self::MSG_KICKED];
            }

            return ['access' => 'granted'];
        }

        return ['access' => 'revoked', 'message' => self::MSG_KICKED];
    }
}
