<?php

namespace App\Http\Resources\Auth;

use App\Http\Resources\Admin\AdminResource;
use App\Http\Resources\Customer\CustomerResource;
use App\Models\Admin;
use App\Models\Customer;
use App\Services\Auth\AuthService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\NewAccessToken;

/**
 * The sign-in reply. This is the only time the plain-text token is ever available. When
 * `mfa_required` is true the token only works on the mfa routes, and no profile is included yet.
 *
 * @property array{account: Admin|Customer, token: NewAccessToken} $resource
 */
class AccessTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        ['account' => $account, 'token' => $token] = $this->resource;

        $isMfaRequired = $token->accessToken->cant(AuthService::FULL_ACCESS);

        return [
            'mfa_required' => $isMfaRequired,
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at,
            'user' => $this->unless($isMfaRequired, fn () => $account instanceof Admin ? (new AdminResource($account))->withSettings() : new CustomerResource($account)),
        ];
    }
}
