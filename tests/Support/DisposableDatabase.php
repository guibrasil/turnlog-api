<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Application;
use RuntimeException;

/**
 * Keeps the tests, which erase every table, away from a database with real records.
 */
final class DisposableDatabase
{
    private const string NAME = 'turnlog_test';

    public static function ensure(Application $app): void
    {
        $config = $app['config'];
        $connection = $config->get('database.connections.'.$config->get('database.default'));

        if (! self::isDisposable($connection)) {
            throw new RuntimeException('Tests run only in memory, or on '.self::NAME.' at 127.0.0.1. Try `php artisan config:clear`.');
        }
    }

    /** @param array<string, mixed> $connection */
    public static function isDisposable(array $connection): bool
    {
        if (filled($connection['url'] ?? null) || filled($connection['unix_socket'] ?? null)) {
            return false;
        }

        return match ($connection['driver']) {
            'sqlite' => $connection['database'] === ':memory:',
            'mysql' => $connection['host'] === '127.0.0.1' && $connection['database'] === self::NAME,
            default => false,
        };
    }
}
