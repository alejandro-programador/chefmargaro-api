<?php

namespace App\Http\Resources\Api\V1;

use App\Support\BranchAvailability;
use App\Support\BranchSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'branch_id' => $this->branch_id,
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'available' => BranchAvailability::isEnabled($this->name),
            'opens_at' => $this->opens_at,
            'closes_at' => $this->closes_at,
            'warning_minutes' => (int) $this->warning_minutes,
            'orders_paused' => (bool) $this->orders_paused,
            'msg_closing_soon' => $this->msg_closing_soon,
            'msg_closed_checkout' => $this->msg_closed_checkout,
            'msg_resting' => $this->msg_resting,
            'ordering' => BranchSchedule::status($this->resource),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
