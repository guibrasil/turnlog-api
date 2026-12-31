<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;

/**
 * Days, weeks and months as they are where the collector is.
 */
final readonly class CollectorCalendar
{
    private CarbonImmutable $today;

    public function __construct(private DateTimeZone $timeZone)
    {
        $this->today = CarbonImmutable::today($timeZone);
    }

    /** @return list<string> Today first. */
    public function nextDays(int $count): array
    {
        return array_map(
            fn (int $days): string => $this->today->addDays($days)->toDateString(),
            range(0, $count - 1),
        );
    }

    /**
     * Weeks start on Monday everywhere, so that a weekend is never split.
     *
     * @return list<string> The Monday of each week, this week first.
     */
    public function weeks(int $count): array
    {
        $monday = $this->today->startOfWeek(CarbonInterface::MONDAY);

        return array_map(
            fn (int $weeks): string => $monday->addWeeks($weeks)->toDateString(),
            range(0, $count - 1),
        );
    }

    public function startOfMonth(int $monthsAgo = 0): CarbonImmutable
    {
        return $this->today->startOfMonth()->subMonths($monthsAgo);
    }

    /** The date one year later. February 29 gives February 28. */
    public function firstAnniversary(CarbonInterface $moment): string
    {
        return $moment->toImmutable()->setTimezone($this->timeZone)->addYearNoOverflow()->toDateString();
    }
}
