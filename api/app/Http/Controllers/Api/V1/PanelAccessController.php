<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PanelAccessService;
use App\Services\PanelActor;
use Illuminate\Http\Request;

/**
 * Login del panel con espera de autorización y un solo dispositivo
 * para cuentas que no son superadmin.
 */
class PanelAccessController extends Controller
{
    public function __construct(private readonly PanelAccessService $access, private readonly PanelActor $actor)
    {
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_id' => ['required', 'string', 'max:64'],
            'device_label' => ['nullable', 'string', 'max:180'],
        ]);

        $user = $this->access->findUserByCredentials($credentials['email'], $credentials['password']);
        if (! $user) {
            return response()->json([
                'message' => 'Invalid credentials.',
                'errors' => [
                    'email' => ['Las credenciales no son válidas.'],
                ],
            ], 422);
        }

        if (! $this->access->isSuperAdmin($user) && ! $this->access->tablesReady()) {
            return response()->json([
                'message' => 'Falta crear las tablas de autorizaciones. Ejecuta el SQL en phpMyAdmin.',
            ], 503);
        }

        $result = $this->access->startLogin(
            $user,
            $credentials['device_id'],
            (string) ($credentials['device_label'] ?? ''),
        );

        if (($result['access'] ?? '') === 'granted') {
            return response()->json([
                'message' => 'Login successful',
                'access' => 'granted',
                'data' => $result['data'],
            ]);
        }

        return response()->json([
            'message' => $result['message'],
            'access' => 'pending',
            'request_id' => $result['request_id'],
            'wait_token' => $result['wait_token'],
        ]);
    }

    public function status(Request $request)
    {
        if (! $this->access->tablesReady()) {
            return response()->json([
                'message' => 'Falta crear las tablas de autorizaciones. Ejecuta el SQL en phpMyAdmin.',
            ], 503);
        }

        $waitToken = trim((string) $request->query('wait_token', $request->input('wait_token', '')));
        if ($waitToken === '') {
            return response()->json(['message' => 'Falta la solicitud de acceso.'], 422);
        }

        return response()->json($this->access->waitStatus($waitToken));
    }

    public function session(Request $request)
    {
        if (! $this->access->tablesReady()) {
            return response()->json(['access' => 'granted']);
        }

        $sessionToken = trim((string) ($request->header('X-Panel-Session') ?: $request->input('session_token', '')));
        $deviceId = trim((string) ($request->header('X-Device-Id') ?: $request->input('device_id', '')));
        if ($sessionToken === '' || $deviceId === '') {
            return response()->json(['access' => 'granted']);
        }

        return response()->json($this->access->sessionCheck($sessionToken, $deviceId));
    }

    public function index(Request $request)
    {
        if (! $this->superAdmin($request)) {
            return response()->json(['message' => 'Solo el superadmin ve las autorizaciones.'], 403);
        }

        if (! $this->access->tablesReady()) {
            return response()->json([
                'message' => 'Falta crear las tablas de autorizaciones. Ejecuta el SQL en phpMyAdmin.',
            ], 503);
        }

        return response()->json([
            'data' => $this->access->listRequests(),
        ]);
    }

    public function decide(Request $request)
    {
        $superAdmin = $this->superAdmin($request);
        if (! $superAdmin) {
            return response()->json(['message' => 'Solo el superadmin autoriza o rechaza.'], 403);
        }

        if (! $this->access->tablesReady()) {
            return response()->json([
                'message' => 'Falta crear las tablas de autorizaciones. Ejecuta el SQL en phpMyAdmin.',
            ], 503);
        }

        $payload = $request->validate([
            'id' => ['required', 'integer'],
            'status' => ['required', 'in:approved,rejected,paused,resumed,revoked'],
        ]);

        // Pausar, reactivar y revocar actúan sobre un acceso ya autorizado; autorizar y rechazar, sobre uno pendiente.
        $result = in_array($payload['status'], ['paused', 'resumed', 'revoked'], true)
            ? $this->access->manage((int) $payload['id'], $payload['status'], $superAdmin)
            : $this->access->decide((int) $payload['id'], $payload['status'], $superAdmin);
        if (! $result['ok']) {
            return response()->json(['message' => $result['message']], $result['status'] ?? 422);
        }

        return response()->json(['message' => $result['message']]);
    }

    /** Sin sesión real responde 401 para que el panel pida entrar otra vez. */
    private function superAdmin(Request $request): ?User
    {
        $user = $this->actor->user($request) ?? abort(401, 'Vuelve a iniciar sesión.');

        return $this->access->isSuperAdmin($user) ? $user : null;
    }
}
