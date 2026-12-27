<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\UserSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read UserSession $resource
 */
class SessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->resource->token,
            'is_new_user' => $this->resource->isNewUser,
            'user' => new UserResource($this->resource->user),
        ];
    }
}
