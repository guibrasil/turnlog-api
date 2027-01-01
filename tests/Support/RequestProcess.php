<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\ProfilePictureStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * A request that runs at the same time as others, in a process of its own. It can
 * stop after one of its queries, so that a test decides who goes first.
 *
 * Nothing here waits for a fixed time: the process says when it has stopped or
 * finished, and the database says when it is waiting for a lock.
 */
final class RequestProcess
{
    private const int TIMEOUT_SECONDS = 30;

    /** Enough for the two requests of a test, and for the next two to start meanwhile. */
    private const int SPARES = 4;

    /** @var list<array{Process, InputStream}> Started, and waiting for a request. */
    private static array $spares = [];

    private readonly Process $process;

    private readonly InputStream $input;

    private string $unread = '';

    private bool $hasStarted = false;

    private ?float $deadline = null;

    private ?RequestResult $result = null;

    /** @param ?int $pauseAfter The number of the query to stop after, from 1. */
    public function __construct(private readonly ApiRequest $request, private readonly ?int $pauseAfter = null)
    {
        [$this->process, $this->input] = array_shift(self::$spares) ?? self::start();

        while (count(self::$spares) < self::SPARES) {
            self::$spares[] = self::start();
        }
    }

    /** Waits until the process is ready. */
    public function prepare(): self
    {
        $this->nextEvent();

        return $this;
    }

    /** Lets a prepared request start, or go on after it stopped. */
    public function go(): self
    {
        $this->input->write(($this->hasStarted ? 'go' : json_encode([
            ...$this->request->toArray(),
            'pictures' => Storage::disk(ProfilePictureStore::DISK)->path(''),
            'pause_after' => $this->pauseAfter,
        ], JSON_THROW_ON_ERROR))."\n");
        $this->hasStarted = true;

        return $this;
    }

    /** Returns when it has stopped, has finished, or is waiting for a lock. */
    public function untilItStops(): self
    {
        while ($this->readEvent() === null && ! $this->isWaitingForLock()) {
            usleep(2_000);
        }

        return $this;
    }

    public function isFinished(): bool
    {
        return $this->result !== null;
    }

    public function result(): RequestResult
    {
        while ($this->result === null) {
            $this->nextEvent();
        }

        $this->input->close();
        $this->process->wait();

        return $this->result;
    }

    /**
     * Only one process runs while the others are stopped, so a waiting one is this one.
     * The table innodb_trx would name it, but isn't renewed while it is read this often.
     */
    private function isWaitingForLock(): bool
    {
        return (int) DB::selectOne("show global status like 'Innodb_row_lock_current_waits'")->Value > 0;
    }

    /** @return array<string, mixed> */
    private function nextEvent(): array
    {
        while (($event = $this->readEvent()) === null) {
            usleep(1_000);
        }

        return $event;
    }

    /** @return ?array<string, mixed> */
    private function readEvent(): ?array
    {
        $this->deadline ??= microtime(true) + self::TIMEOUT_SECONDS;

        if (microtime(true) > $this->deadline) {
            throw new RuntimeException('The request took too long. Another may hold what it needs.');
        }

        // Asked first, so that what it said just before it ended is still read.
        $hasEnded = $this->process->isTerminated();
        $this->unread .= $this->process->getIncrementalOutput();
        $end = strpos($this->unread, "\n");

        if ($end === false) {
            return $hasEnded
                ? throw new RuntimeException('The request ended early: '.$this->process->getErrorOutput().$this->unread)
                : null;
        }

        $event = json_decode(substr($this->unread, 0, $end), true, flags: JSON_THROW_ON_ERROR);
        $this->unread = substr($this->unread, $end + 1);

        if ($event['event'] === 'done') {
            $this->result = new RequestResult($event['status'], $event['body'], $event['errors'], $event['queries']);
        }

        return $event;
    }

    /** @return array{Process, InputStream} */
    private static function start(): array
    {
        $input = new InputStream;
        $process = new Process(
            [PHP_BINARY, ...self::fasterStart(), __DIR__.'/request-process.php'],
            env: self::settings(),
            input: $input,
            timeout: null,
        );
        $process->start();

        return [$process, $input];
    }

    /** @return list<string> Keeps the compiled code between processes, which halves the time they take to start. */
    private static function fasterStart(): array
    {
        $folder = sys_get_temp_dir().'/turnlog-opcache';
        is_dir($folder) || mkdir($folder, 0700);

        return ['-d', 'opcache.enable_cli=1', '-d', 'opcache.file_cache_only=1', '-d', "opcache.file_cache={$folder}"];
    }

    /** @return array<string, string> Those of these tests, so that .env never decides the database. */
    private static function settings(): array
    {
        $database = config('database.connections.mysql');

        return [
            'APP_ENV' => 'testing',
            'APP_KEY' => config('app.key'),
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => $database['database'],
            'DB_HOST' => $database['host'],
            'DB_PASSWORD' => '',
            'DB_PORT' => (string) $database['port'],
            'DB_SOCKET' => '',
            'DB_URL' => '',
            'DB_USERNAME' => $database['username'],
            'MAIL_MAILER' => 'array',
            'SESSION_DRIVER' => 'array',
        ];
    }
}
