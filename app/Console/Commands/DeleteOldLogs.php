<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OldLogCleaner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run it every day, just after midnight UTC, with a cron job of its own, for
 * the same reason as RevokePendingAppleSignIns.
 */
#[Signature('logs:delete-old')]
#[Description('Delete error logs that are 14 days old')]
class DeleteOldLogs extends Command
{
    public function handle(OldLogCleaner $cleaner): int
    {
        $result = $cleaner->clean();

        $this->line("Deleted: {$result->deleted}. Kept: {$result->kept}.");

        if ($result->failed > 0) {
            $this->error("Could not delete: {$result->failed}.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
