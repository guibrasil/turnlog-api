<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->travelTo('2026-12-15 00:10:00');
    $this->folder = sys_get_temp_dir().'/turnlog-logs-'.bin2hex(random_bytes(6));
    File::makeDirectory($this->folder);
    config(['logging.channels.daily.path' => $this->folder.'/laravel.log']);

    // Writes a file, last changed at the given time.
    $this->write = function (string $name, string $changed = '2026-12-15 00:00:00', string $text = "text\n"): void {
        File::put("{$this->folder}/{$name}", $text);
        touch("{$this->folder}/{$name}", strtotime("{$changed} UTC"));
    };
    $this->names = fn (): array => array_values(array_diff(scandir($this->folder), ['.', '..']));
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->folder);
});

describe('daily logs', function (): void {
    it('deletes them on the 14th day, without any new error', function (): void {
        array_map($this->write, [
            'laravel-2026-10-03.log',
            'laravel-2026-11-30.log',
            'laravel-2026-12-01.log',
            'laravel-2026-12-02.log',
            'laravel-2026-12-15.log',
        ]);

        $this->artisan('logs:delete-old')->expectsOutput('Deleted: 3. Kept: 2.')->assertSuccessful()->run();

        expect(($this->names)())->toBe(['laravel-2026-12-02.log', 'laravel-2026-12-15.log']);
    });

    it('goes by the date in the name, not by the last change', function (): void {
        ($this->write)('laravel-2026-12-01.log', changed: '2026-12-15 00:00:00');
        ($this->write)('laravel-2026-12-02.log', changed: '2026-01-01 00:00:00');

        $this->artisan('logs:delete-old')->assertSuccessful()->run();

        expect(($this->names)())->toBe(['laravel-2026-12-02.log']);
    });

    it('keeps them until the day is over in UTC', function (): void {
        $this->travelTo('2026-12-14 23:59:59');
        ($this->write)('laravel-2026-12-01.log');

        $this->artisan('logs:delete-old')->expectsOutput('Deleted: 0. Kept: 1.')->assertSuccessful();
    });
});

describe('the single log', function (): void {
    it('is deleted when its first entry is old, even if it has new ones', function (): void {
        ($this->write)('laravel.log', text: "[2026-12-01 23:59:59] production.ERROR: Old\n#0 trace\n[2026-12-15 00:00:00] production.ERROR: New\n");

        $this->artisan('logs:delete-old')->expectsOutput('Deleted: 1. Kept: 0.')->assertSuccessful()->run();

        expect(($this->names)())->toBe([]);
    });

    it('is kept while its first entry is newer', function (): void {
        ($this->write)('laravel.log', changed: '2026-01-01 00:00:00', text: "[2026-12-02 00:00:00] production.ERROR: Newer\n");

        $this->artisan('logs:delete-old')->expectsOutput('Deleted: 0. Kept: 1.')->assertSuccessful();
    });

    it('skips lines that do not start an entry', function (): void {
        ($this->write)('laravel.log', text: "#12 the end of a trace\n[2026-13-45 00:00:00] not a date\n[2026-11-01 08:00:00] production.ERROR: Old\n");

        $this->artisan('logs:delete-old')->expectsOutput('Deleted: 1. Kept: 0.')->assertSuccessful();
    });

    it('goes by the last change when it has no date', function (string $changed, string $output): void {
        ($this->write)('laravel.log', changed: $changed, text: "no date here\n");

        $this->artisan('logs:delete-old')->expectsOutput($output)->assertSuccessful();
    })->with([
        'old' => ['2026-12-01 23:59:59', 'Deleted: 1. Kept: 0.'],
        'newer' => ['2026-12-02 00:00:00', 'Deleted: 0. Kept: 1.'],
    ]);
});

it('never deletes anything else', function (): void {
    $others = [
        '.gitignore',
        'laravel-2026-01-01.log.gz',
        'laravel-2026-01-01.txt',
        'laravel-2026-02-30.log',
        'laravel-2026-01.log',
        'laravel-2026-01-01.log.d',
        'my-laravel-2026-01-01.log',
        'notes.log',
        'other-2026-01-01.log',
    ];
    foreach ($others as $name) {
        ($this->write)($name, changed: '2026-01-01 00:00:00', text: "[2026-01-01 00:00:00] production.ERROR: Old\n");
    }
    // A folder and a link with the name of an old log, and an old log in another folder.
    File::makeDirectory("{$this->folder}/laravel-2026-01-02.log");
    ($this->write)('laravel-2026-01-02.log/laravel-2026-01-01.log');
    symlink("{$this->folder}/notes.log", "{$this->folder}/laravel-2026-01-03.log");
    $before = ($this->names)();

    $this->artisan('logs:delete-old')->expectsOutput('Deleted: 0. Kept: 0.')->assertSuccessful()->run();

    expect(($this->names)())->toBe($before)
        ->and("{$this->folder}/laravel-2026-01-02.log/laravel-2026-01-01.log")->toBeFile();
});

it('does nothing without a log folder', function (): void {
    File::deleteDirectory($this->folder);

    $this->artisan('logs:delete-old')->expectsOutput('Deleted: 0. Kept: 0.')->assertSuccessful();
});

it('goes on after a file it cannot delete, and then fails', function (): void {
    array_map($this->write, ['laravel-2026-11-01.log', 'laravel-2026-11-02.log', 'laravel-2026-12-15.log']);
    $this->app->instance(Filesystem::class, new class extends Filesystem
    {
        public function delete($paths): bool
        {
            return str_ends_with($paths, '2026-11-01.log') ? false : parent::delete($paths);
        }
    });

    $this->artisan('logs:delete-old')
        ->expectsOutput('Deleted: 1. Kept: 1.')
        ->expectsOutput('Could not delete: 1.')
        ->assertFailed()
        ->run();

    expect(($this->names)())->toBe(['laravel-2026-11-01.log', 'laravel-2026-12-15.log']);
});
