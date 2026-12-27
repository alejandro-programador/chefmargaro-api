<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\DeliveryZoneService;
use App\Services\PanelAccessService;
use App\Services\PanelActor;
use App\Support\Delivery\DeliveryActions;
use App\Support\Delivery\DeliveryQuote;
use Illuminate\Http\Request;
use InvalidArgumentException;

class DeliveryZoneController extends Controller
{
    private const REASONS = [
        'no_coverage' => 'Aún no entregamos en esa ubicación.',
        'schedule' => 'A esta hora ya no entregamos en esa ubicación.',
        'too_far' => 'Esa ubicación está demasiado lejos de la sede.',
        'distance' => 'Esa ubicación está fuera de nuestra zona de delivery.',
        'outside_perimeter' => 'Esa ubicación está fuera de nuestra zona de delivery.',
        'special_zone' => 'La sede tiene que confirmar el delivery a esa ubicación.',
        'overlapping_zones' => 'La sede tiene que confirmar el delivery a esa ubicación.',
    ];

    public function __construct(
        private readonly DeliveryZoneService $zones,
        private readonly PanelActor $actor,
        private readonly PanelAccessService $access,
    ) {
    }

    /** Público: precio del delivery con la misma respuesta que ya leen la web y el chatbot. */
    public function quote(Request $request)
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        $quote = $this->zones->quote((float) $data['latitude'], (float) $data['longitude'], isset($data['branch_id']) ? (int) $data['branch_id'] : null);
        $common = [
            'status' => $quote['status'],
            'branch' => $quote['branch'],
            'branch_id' => $quote['branch_id'],
            'distance_km' => round($quote['distance_km'], 2),
            'version' => $quote['version'],
            // Punto de la sede, para dibujarla en el mapa del comprador.
            'origin' => $quote['origin'],
        ];
        if ($quote['status'] !== DeliveryQuote::AVAILABLE) {
            return response()->json(['available' => false, 'reason' => self::REASONS[$quote['reason']]] + $common);
        }

        return response()->json([
            'available' => true,
            'radius' => $quote['radius'],
            'base_rate' => $quote['base'],
            'surcharge' => $quote['surcharge'],
            'total' => $quote['price'],
            'restriction' => null,
        ] + $common);
    }

    public function me(Request $request)
    {
        $user = $this->person($request);

        return response()->json(['data' => [
            'user_id' => (int) $user->user_id,
            'is_superadmin' => $this->access->isSuperAdmin($user),
            'branches' => $this->zones->branchesFor($user),
            'groups' => DeliveryActions::GROUPS,
        ]]);
    }

    public function show(Request $request, int $branch)
    {
        [, $actions] = $this->allowed($request, $branch);

        return $this->draftResponse($branch, $actions);
    }

    public function update(Request $request, int $branch)
    {
        [$user, $actions] = $this->allowed($request, $branch);
        $data = $request->validate([
            'config' => ['required', 'array'],
            'revision' => ['required', 'integer'],
            'import' => ['sometimes', 'boolean'],
        ]);
        try {
            // input() y no validated(): la forma completa la revisa DeliveryConfig.
            $this->zones->save($branch, $request->input('config'), (int) $data['revision'], $user, $request->boolean('import'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->draftResponse($branch, $actions);
    }

    /** Prueba un punto en el borrador, sin tocar la tienda. */
    public function simulate(Request $request, int $branch)
    {
        $this->allowed($request, $branch, 'simulate');
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'time' => ['nullable', 'date_format:H:i'],
        ]);
        $minutes = isset($data['time']) ? DeliveryQuote::minutes($data['time']) : DeliveryZoneService::minutesNow();
        $point = [(float) $data['latitude'], (float) $data['longitude'], $minutes];

        return response()->json(['data' => [
            'draft' => DeliveryQuote::resolve($this->zones->draft($branch)->config, ...$point),
            'published' => DeliveryQuote::resolve($this->zones->published($branch)->config, ...$point),
        ]]);
    }

    public function publish(Request $request, int $branch)
    {
        [$user, $actions] = $this->allowed($request, $branch, 'publish');
        $data = $request->validate(['revision' => ['required', 'integer']]);
        $this->zones->publish($branch, (int) $data['revision'], $user);

        return $this->draftResponse($branch, $actions);
    }

    public function versions(Request $request, int $branch)
    {
        $this->allowed($request, $branch, 'restore');

        return response()->json(['data' => $this->zones->versions($branch)]);
    }

    public function restore(Request $request, int $branch)
    {
        [$user, $actions] = $this->allowed($request, $branch, 'restore');
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer']]);
        $this->zones->restore($branch, (int) $data['version'], (int) $data['revision'], $user);

        return $this->draftResponse($branch, $actions);
    }

    public function people(Request $request, int $branch)
    {
        $this->superAdmin($request);

        return response()->json(['data' => $this->zones->people($branch)]);
    }

    public function allow(Request $request, int $branch)
    {
        $user = $this->superAdmin($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'actions' => ['present', 'array'],
            'actions.*' => ['string', 'in:'.implode(',', DeliveryActions::all())],
        ]);
        $this->zones->allow($branch, (int) $data['user_id'], $data['actions'], $user);

        return response()->json(['data' => $this->zones->people($branch)]);
    }

    public function logs(Request $request, int $branch)
    {
        $this->superAdmin($request);

        return response()->json(['data' => $this->zones->logs($branch)]);
    }

    private function draftResponse(int $branch, array $actions)
    {
        $draft = $this->zones->draft($branch);
        $published = $this->zones->published($branch);

        return response()->json(['data' => [
            'config' => DeliveryActions::visible($draft->config, $actions),
            'revision' => (int) $draft->revision,
            'updated_by' => $draft->user_name,
            'updated_at' => $draft->updated_at,
            'version' => (int) $published->version,
            'has_changes' => $draft->config != $published->config,
            'actions' => $actions,
            // Lo que cambiaría en la tienda al publicar.
            'changes' => in_array('publish', $actions, true) ? DeliveryZoneService::changes($published->config, $draft->config)['changes'] : [],
        ]]);
    }

    /** @return array{0: User, 1: list<string>} */
    private function allowed(Request $request, int $branch, ?string $action = null): array
    {
        $user = $this->person($request);
        $actions = $this->zones->actions($user, $branch);
        abort_if($actions === [], 403, 'No tienes acceso a las zonas de esta sede.');
        abort_if($action !== null && ! in_array($action, $actions, true), 403, 'Te falta permiso para: '.DeliveryActions::label((string) $action).'.');

        return [$user, $actions];
    }

    private function person(Request $request): User
    {
        return $this->actor->user($request) ?? abort(401, 'Vuelve a iniciar sesión para entrar a las zonas de delivery.');
    }

    private function superAdmin(Request $request): User
    {
        $user = $this->person($request);
        abort_unless($this->access->isSuperAdmin($user), 403, 'Solo el superadmin da estos permisos.');

        return $user;
    }
}
