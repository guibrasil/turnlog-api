<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Another device can delete the account while a request is being answered. The
 * database then refuses to save anything for it, and the collector is signed out.
 * That isn't a fault of ours, so it is answered as any other ended session.
 */
final class DeletedAccountMapper
{
    /** A row that points at another that doesn't exist, among others. */
    private const string INTEGRITY_VIOLATION = '23000';

    public function map(QueryException $e): Throwable
    {
        return $e->getCode() === self::INTEGRITY_VIOLATION && $this->accountIsGone()
            ? new AuthenticationException
            : $e;
    }

    private function accountIsGone(): bool
    {
        $id = Auth::id();

        return $id !== null && User::whereKey($id)->doesntExist();
    }
}
