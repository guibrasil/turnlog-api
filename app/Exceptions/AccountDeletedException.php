<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The account was deleted between finding it and using it.
 */
final class AccountDeletedException extends RuntimeException {}
