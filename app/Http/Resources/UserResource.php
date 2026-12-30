<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'picture_url' => $this->pictureUrl(),
            'email_verified_at' => $this->email_verified_at?->toIso8601ZuluString(),
            'providers' => $this->providers(),
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }

    /** Opens only with the collector's own token. */
    private function pictureUrl(): ?string
    {
        return $this->picture_version === null
            ? null
            : route('profile.picture', ['version' => $this->picture_version]);
    }
}
