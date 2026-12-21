<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Avisa al panel por Firebase RTDB cuando hay una solicitud de acceso
 * o cuando cambia la sesión activa de una cuenta.
 */
class FirebasePanelAccessNotifier
{
    public static function notifyRequest(int $requestId, string $status, ?int $userId = null): void
    {
        self::put('panel_access_requests/'.$requestId, [
            'request_id' => $requestId,
            'status' => $status,
            'user_id' => $userId,
            'updated_at' => (int) round(microtime(true) * 1000),
        ]);

        self::put('panel_access_inbox', [
            'request_id' => $requestId,
            'status' => $status,
            'updated_at' => (int) round(microtime(true) * 1000),
        ]);
    }

    public static function notifySession(int $userId, string $sessionToken, string $deviceId): void
    {
        self::put('panel_sessions/'.$userId, [
            'user_id' => $userId,
            'session_token' => $sessionToken,
            'device_id' => $deviceId,
            'updated_at' => (int) round(microtime(true) * 1000),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function put(string $path, array $payload): void
    {
        if (! (bool) config('services.firebase.enabled', true)) {
            return;
        }

        $databaseUrl = rtrim((string) config('services.firebase.database_url'), '/');
        if ($databaseUrl === '') {
            return;
        }

        $url = $databaseUrl.'/'.$path.'.json';
        $auth = trim((string) config('services.firebase.auth_token'));
        if ($auth !== '') {
            $url .= (str_contains($url, '?') ? '&' : '?').'auth='.urlencode($auth);
        }

        $send = function () use ($url, $payload, $path) {
            try {
                $response = Http::timeout(5)
                    ->acceptJson()
                    ->asJson()
                    ->put($url, $payload);

                if ($response->failed()) {
                    Log::warning('Firebase no avisó el acceso del panel', [
                        'path' => $path,
                        'http' => $response->status(),
                        'body' => mb_substr($response->body(), 0, 300),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('No se pudo conectar con Firebase para el acceso del panel', [
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        };

        if (app()->runningInConsole()) {
            $send();
        } else {
            app()->terminating($send);
        }
    }
}
