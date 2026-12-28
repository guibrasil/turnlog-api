<?php

declare(strict_types=1);

namespace App\Identity;

use App\Enums\SocialProvider;

/**
 * Who a collector is, according to Apple or Google.
 */
final readonly class ProviderIdentity
{
    /**
     * @param  string  $userId  never changes, unlike the email
     * @param  string|null  $verifiedEmail  null unless the provider says it is verified
     */
    public function __construct(
        public SocialProvider $provider,
        public string $userId,
        public ?string $verifiedEmail,
        public ?string $name = null,
    ) {}
}
