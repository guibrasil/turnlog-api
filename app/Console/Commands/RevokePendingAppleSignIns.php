<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AppleRevocationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;

/**
 * Run it every hour with a cron job of its own. Laravel's scheduler starts
 * commands with proc_open, which the hosting blocks.
 */
#[Signature('apple:revoke-pending')]
#[Description('Try again to revoke the Apple sign-ins of deleted accounts')]
class RevokePendingAppleSignIns extends Command implements Isolatable
{
    /** One run at a time, without needing the --isolated option. */
    protected $isolated = true;

    public function handle(AppleRevocationService $revocations): int
    {
        $result = $revocations->attemptAll();

        $this->line("Revoked: {$result->revoked}. Waiting: {$result->waiting}. Given up: {$result->givenUp}.");

        return self::SUCCESS;
    }
}
