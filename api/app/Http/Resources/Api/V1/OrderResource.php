<?php

namespace App\Http\Resources\Api\V1;

use App\Support\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->order_id,
            'order_id' => $this->order_id,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', function () {
                return new CustomerResource($this->customer);
            }),
            'order_date' => $this->order_date,
            'total_amount' => (float) $this->total_amount,
            'payment_status' => $this->payment_status,
            'delivery_type' => $this->delivery_type,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', function () {
                return new BranchResource($this->branch);
            }),
            'customer_phone' => $this->customer_phone,
            'customer_cedula' => $this->customer_cedula,
            'notes' => $this->notes,
            'invoice_requested' => (bool) ($this->invoice_requested ?? false),
            'invoice_rif' => $this->invoice_rif ?? null,
            'invoice_name' => $this->invoice_name ?? null,
            'invoice_phone' => $this->invoice_phone ?? null,
            'order_status' => $this->order_status,
            'order_status_admin_label' => OrderStatus::adminLabel($this->order_status, $this->delivery_type),
            'order_status_customer_label' => OrderStatus::customerLabel($this->order_status, $this->delivery_type),
            'order_status_options' => OrderStatus::adminOptionsFor((string) ($this->delivery_type ?? 'pickup')),
            'delivery_agent_uid' => $this->delivery_agent_uid ?? null,
            'delivery_agent_name' => $this->delivery_agent_name ?? null,
            'tracking_token' => $this->tracking_token,
            'xetux_order_id' => $this->xetux_order_id,
            'xetux_tracking_number' => $this->xetux_tracking_number,
            'tracking_link' => $this->tracking_token 
                ? (rtrim(config('app.frontend_url', 'http://localhost:3000'), '/') . '/order-tracking/' . $this->tracking_token)
                : null,
            'order_items' => $this->whenLoaded('orderItems', function () {
                return OrderItemResource::collection($this->orderItems);
            }),
            'payments' => $this->whenLoaded('payments', function () {
                return PaymentResource::collection($this->payments);
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
