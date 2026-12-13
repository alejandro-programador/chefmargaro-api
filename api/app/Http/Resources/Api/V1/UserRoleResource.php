<?php

namespace App\Http\Resources\Api\V1;

use App\Support\PanelPermissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserRoleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'role_id' => $this->role_id,
            'role_name' => $this->role_name,
            'description' => $this->description,
            'permission_ids' => $this->whenLoaded('rolePermissions', fn () => $this->rolePermissions->pluck('permission_id')->values()->all()),
            // Secciones del panel que ve este rol (lo mismo que entrega el login).
            'permissions' => $this->whenLoaded('rolePermissions', fn () => PanelPermissions::forRole($this->resource)),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
