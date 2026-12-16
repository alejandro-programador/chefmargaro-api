<?php

namespace App\Http\Resources\Api\V1;

use App\Support\BranchAvailability;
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
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
