<?php

namespace App\Domains\AccessControl\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status,
            'must_change_password' => (bool) $this->must_change_password,
            'is_super_admin' => $this->resource->isSuperAdmin(),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            'permissions' => $this->when(
                $this->resource->relationLoaded('permissions'),
                fn () => $this->resource->getAllPermissions()->pluck('name'),
            ),
            'branches' => BranchResource::collection($this->whenLoaded('branches')),
            'is_default' => $this->when(
                $this->resource->relationLoaded('pivot'),
                fn () => (bool) $this->resource->pivot->is_default,
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
