<?php

declare(strict_types=1);

use Tests\Support\DisposableDatabase;

it('lets the tests use a database made for them', function (array $connection): void {
    expect(DisposableDatabase::isDisposable($connection))->toBeTrue();
})->with([
    'in memory' => [['driver' => 'sqlite', 'url' => '', 'database' => ':memory:']],
    'in the container' => [['driver' => 'mysql', 'url' => '', 'host' => '127.0.0.1', 'unix_socket' => '', 'database' => 'turnlog_test']],
]);

it('keeps the tests away from any other database', function (array $changes): void {
    $connection = ['driver' => 'mysql', 'url' => '', 'host' => '127.0.0.1', 'unix_socket' => '', 'database' => 'turnlog_test'];

    expect(DisposableDatabase::isDisposable([...$connection, ...$changes]))->toBeFalse();
})->with([
    'another name' => [['database' => 'turnlog']],
    'a longer name' => [['database' => 'turnlog_test_copy']],
    'another computer' => [['host' => 'db.example.com']],
    'localhost, which can be a socket' => [['host' => 'localhost']],
    'an address that replaces the others' => [['url' => 'mysql://db.example.com/turnlog']],
    'a socket' => [['unix_socket' => '/tmp/mysql.sock']],
    'a local file' => [['driver' => 'sqlite', 'database' => 'database/database.sqlite']],
    'another kind' => [['driver' => 'pgsql']],
]);
