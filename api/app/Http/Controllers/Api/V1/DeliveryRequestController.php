<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DeliveryRequestService;
use App\Services\DeliveryZoneService;
use App\Services\PanelActor;
use Illuminate\Http\Request;

class DeliveryRequestController extends Controller
{
    public function __construct(
        private readonly DeliveryRequestService $requests,
        private readonly DeliveryZoneService $zones,
        private readonly PanelActor $actor,
    ) {
    }

    /** Público: el comprador pide que la sede le ponga precio a su ubicación. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'cart_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,64}$/'],
            'branch_id' => ['required', 'integer', 'exists:branches,branch_id'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'reference' => ['nullable', 'string', 'max:500'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'subtotal' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        return response()->json(['data' => $this->requests->forCustomer($this->requests->open($data))], 201);
    }

    public function show(string $token)
    {
        return response()->json(['data' => $this->requests->forCustomer($this->requests->byToken($token))]);
    }

    public function decide(Request $request, string $token)
    {
        $data = $request->validate(['decision' => ['required', 'in:accept,reject,cancel']]);

        return response()->json(['data' => $this->requests->forCustomer($this->requests->decide($token, $data['decision']))]);
    }

    public function inbox(Request $request)
    {
        return response()->json(['data' => $this->requests->inbox($this->person($request))]);
    }

    public function index(Request $request, int $branch)
    {
        $actions = $this->zones->actions($this->person($request), $branch);
        abort_unless(in_array('view_requests', $actions, true), 403, 'Te falta permiso para: Ver las solicitudes.');
        $data = $request->validate(['scope' => ['nullable', 'in:open,sent,all']]);

        return response()->json(['data' => $this->requests->listing($branch, $data['scope'] ?? 'open', $actions)]);
    }

    public function attend(Request $request, int $branch, int $id)
    {
        $user = $this->person($request);
        $data = $request->validate([
            'step' => ['required', 'in:take,offer,no_coverage,refer'],
            'price' => ['required_if:step,offer', 'nullable', 'numeric'],
        ]);

        return response()->json(['data' => $this->requests->attend(
            $branch, $id, $data['step'], isset($data['price']) ? (float) $data['price'] : null, $user, $this->zones->actions($user, $branch)
        )]);
    }

    private function person(Request $request): \App\Models\User
    {
        return $this->actor->user($request) ?? abort(401, 'Vuelve a iniciar sesión.');
    }
}
