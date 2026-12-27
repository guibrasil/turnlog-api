<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/** Runs the action with the normal log going to a new file, and returns what was written. */
function logWrittenDuring(Closure $action): string
{
    $path = tempnam(sys_get_temp_dir(), 'turnlog-log-');
    config(['logging.default' => 'single', 'logging.channels.single.path' => $path, 'logging.channels.single.level' => 'debug']);

    try {
        $action();

        return (string) file_get_contents($path);
    } finally {
        unlink($path);
    }
}
