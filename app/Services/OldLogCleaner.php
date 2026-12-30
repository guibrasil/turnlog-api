<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Filesystem\Filesystem;
use SplFileInfo;

/**
 * Deletes old error logs, because a line can contain an email address. The
 * daily log's own limit counts files, not days, and is checked only when a new
 * file starts, so it can keep an old one for months.
 */
class OldLogCleaner
{
    /** The Privacy Policy promises this. */
    public const int DAYS_TO_KEEP = 14;

    public function __construct(private readonly Filesystem $files) {}

    public function clean(): OldLogCleanupResult
    {
        // A daily log's lines start at midnight, so it goes as soon as its 14th day begins.
        $lastOldDay = now()->utc()->subDays(self::DAYS_TO_KEEP)->toDateString();
        $deleted = $kept = $failed = 0;

        foreach ($this->startDays() as $path => $day) {
            if ($day > $lastOldDay) {
                $kept++;
            } elseif ($this->files->delete($path)) {
                $deleted++;
            } else {
                $failed++;
            }
        }

        return new OldLogCleanupResult($deleted, $kept, $failed);
    }

    /** @return array<string, string> the first day of each log, as 2026-12-31, by its path */
    private function startDays(): array
    {
        $log = new SplFileInfo((string) config('logging.channels.daily.path'));

        if (! $this->files->isDirectory($log->getPath())) {
            return [];
        }

        $days = [];

        foreach ($this->files->files($log->getPath()) as $file) {
            $day = $file->isLink() ? null : $this->startDay($file, $log);

            if ($day !== null) {
                $days[$file->getPathname()] = $day;
            }
        }

        return $days;
    }

    /** Returns null when the file isn't one of the API's logs. */
    private function startDay(SplFileInfo $file, SplFileInfo $log): ?string
    {
        if ($file->getFilename() === $log->getFilename()) {
            return $this->firstEntryDay($file) ?? gmdate('Y-m-d', $file->getMTime());
        }

        $name = preg_quote($log->getBasename('.log'), '/');

        return $this->dayIn($file->getFilename(), "/^{$name}-(\d{4})-(\d{2})-(\d{2})\.log$/D");
    }

    /** The last change of a single log moves with each new error, so it can't tell its age. */
    private function firstEntryDay(SplFileInfo $file): ?string
    {
        if (! $file->isReadable()) {
            return null;
        }

        foreach ($this->files->lines($file->getPathname()) as $line) {
            $day = $this->dayIn($line, '/^\[(\d{4})-(\d{2})-(\d{2})[ T]/');

            if ($day !== null) {
                return $day;
            }
        }

        return null;
    }

    private function dayIn(string $text, string $pattern): ?string
    {
        if (preg_match($pattern, $text, $parts) !== 1) {
            return null;
        }

        [, $year, $month, $day] = $parts;

        return checkdate((int) $month, (int) $day, (int) $year) ? "{$year}-{$month}-{$day}" : null;
    }
}
