<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\EmailCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * How long the apps wait before asking again, and how long the code works. It
 * says nothing about the address, so it can't reveal whether an account exists.
 */
class EmailCodeResource extends JsonResource
{
    public function __construct()
    {
        parent::__construct(null);
    }

    /** @return array<string, int> */
    public function toArray(Request $request): array
    {
        return [
            'resend_in' => EmailCode::RESEND_SECONDS,
            'expires_in' => EmailCode::LIFETIME_SECONDS,
        ];
    }
}
