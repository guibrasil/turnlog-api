<?php

declare(strict_types=1);

namespace App\Exceptions\Identity;

use App\Enums\ErrorCode;
use RuntimeException;

/**
 * A sign-in with Apple or Google was refused. The error code says why.
 */
class IdentityException extends RuntimeException
{
    public function __construct(private readonly ErrorCode $errorCode)
    {
        parent::__construct($errorCode->message());
    }

    public function errorCode(): ErrorCode
    {
        return $this->errorCode;
    }
}
