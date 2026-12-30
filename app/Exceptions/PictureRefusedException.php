<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ErrorCode;
use RuntimeException;

/**
 * A picture was refused. The error code says why.
 */
class PictureRefusedException extends RuntimeException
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
