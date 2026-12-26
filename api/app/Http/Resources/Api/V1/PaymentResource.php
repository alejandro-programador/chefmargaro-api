<?php

namespace App\Http\Resources\Api\V1;

use App\Support\PublicStorageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'payment_id' => $this->payment_id,
            'order_id' => $this->order_id,
            'order' => $this->whenLoaded('order', function () {
                return new OrderResource($this->order);
            }),
            'branch' => $this->whenLoaded('branch', function () {
                return new BranchResource($this->branch);
            }),
            'customer_cedula' => $this->order?->customer_cedula,
            'customer_phone' => $this->order?->customer_phone,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'payment_date' => $this->payment_date,
            'proof_image_url' => PublicStorageUrl::normalize($this->proof_image_url),
            'reference_number' => $this->reference_number ?: $this->order?->xetux_tracking_number,
            'payment_reference_number' => $this->payment_reference_number,
            'reported_amount' => $this->reported_amount,
            'cash_amount' => $this->cash_amount,
            'change_amount' => $this->change_amount,
            'exchange_rate' => $this->exchange_rate,
            'amount_bs' => $this->amount_bs,
            // Nota interna: solo en los endpoints de pagos, nunca en el seguimiento público ni en el checkout.
            'admin_note' => $this->when($request->is('api/v1/payments', 'api/v1/payments/*'), fn () => $this->admin_note),
            'verifications' => $this->whenLoaded('verifications', function () {
                return PaymentVerificationResource::collection($this->verifications);
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
