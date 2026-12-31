<?php

namespace App\Http\Resources\Profile;

use App\Http\Resources\Admin\AdminResource;
use App\Http\Resources\Customer\CustomerResource;
use App\Models\Admin;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user as they see themselves, settings included. Load ProfileService::loadDetails() first.
 *
 * @property Admin|Customer $resource
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource instanceof Admin
            ? (new AdminResource($this->resource))->withSettings()->resolve($request)
            : (new CustomerResource($this->resource))->resolve($request);
    }
}
