<?php

declare(strict_types=1);

namespace App\Exceptions\Identity;

use RuntimeException;

/**
 * Apple or Google can't be reached, or our settings for them are missing or
 * wrong. It isn't the collector's fault, so the message is for our log.
 */
class IdentityProviderUnavailableException extends RuntimeException {}
