<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PanelAccessService;
use App\Services\PanelActor;
use App\Support\HomeSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Inicio de la tienda: leerlo es público, cambiarlo es solo del superadmin. */
class HomeSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return $this->payload(HomeSettings::saved());
    }

    public function update(Request $request, PanelActor $actor, PanelAccessService $access): JsonResponse
    {
        $user = $actor->user($request) ?? abort(401, 'Vuelve a iniciar sesión.');
        abort_unless($access->isSuperAdmin($user), 403, 'Solo el superadmin puede cambiar el inicio de la tienda.');

        $ref = ['required', 'string', 'regex:/^(combo|extra)-[1-9]\d{0,8}$/D'];
        $data = $request->validate([
            'hero' => $ref,
            'plans' => ['required', 'array', 'list', 'size:3'],
            'plans.*.label' => ['required', 'string', 'max:30'],
            'plans.*.items' => ['required', 'array', 'list', 'size:2'],
            'plans.*.items.*' => $ref,
            'news' => ['required', 'array', 'list', 'size:2'],
            'news.*' => $ref,
            'covers' => ['required', 'array:'.implode(',', HomeSettings::COVERS)],
            ...array_fill_keys(array_map(fn ($key) => 'covers.'.$key, HomeSettings::COVERS), $ref),
        ], [
            'required' => 'Falta elegir un producto o escribir el nombre de un botón.',
            'max' => 'El nombre de cada botón puede tener hasta 30 letras.',
            '*' => 'La selección no es válida. Recarga la página e inténtalo de nuevo.',
        ]);

        foreach ([...array_column($data['plans'], 'items'), $data['news']] as $pair) {
            $this->failIf($pair[0] === $pair[1], 'Hay un producto repetido en el mismo grupo.');
        }
        foreach (HomeSettings::refs($data) as $chosen) {
            $this->failIf(HomeSettings::product($chosen) === null, 'Uno de los productos elegidos ya no existe. Recarga la página.');
        }
        $this->failIf(! HomeSettings::product($data['hero'])['image_url'], 'El producto principal necesita una foto.');

        HomeSettings::save($data, $user);

        return $this->payload($data);
    }

    private function failIf(bool $wrong, string $message): void
    {
        if ($wrong) {
            throw ValidationException::withMessages(['home' => $message]);
        }
    }

    private function payload(?array $saved): JsonResponse
    {
        $defaults = HomeSettings::defaults();
        $config = $saved ?? $defaults;

        return response()->json(['data' => [
            'config' => $config,
            'defaults' => $defaults,
            // Va aparte para que la portada no espere a la lista completa de combos.
            'hero' => HomeSettings::product($config['hero']),
        ]]);
    }
}
