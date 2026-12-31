<?php

declare(strict_types=1);

use App\Support\CollectorCalendar;
use Carbon\CarbonImmutable;

afterEach(fn () => CarbonImmutable::setTestNow());

function calendar_at(string $utc, string $timeZone = 'UTC'): CollectorCalendar
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC'));

    return new CollectorCalendar(new DateTimeZone($timeZone));
}

it('starts weeks on Monday where the collector is', function (string $utc, string $timeZone, array $weeks): void {
    expect(calendar_at($utc, $timeZone)->weeks(4))->toBe($weeks);
})->with([
    'Thursday' => ['2026-12-31 12:00:00', 'UTC', ['2026-12-28', '2027-01-04', '2027-01-11', '2027-01-18']],
    'Monday' => ['2026-12-28 00:00:00', 'UTC', ['2026-12-28', '2027-01-04', '2027-01-11', '2027-01-18']],
    'still Sunday behind UTC' => ['2026-12-28 02:30:00', 'America/Sao_Paulo', ['2026-12-21', '2026-12-28', '2027-01-04', '2027-01-11']],
    'already Monday ahead of UTC' => ['2026-12-27 15:30:00', 'Asia/Tokyo', ['2026-12-28', '2027-01-04', '2027-01-11', '2027-01-18']],
    'a clock change' => ['2027-03-24 12:00:00', 'Europe/London', ['2027-03-22', '2027-03-29', '2027-04-05', '2027-04-12']],
]);

it('starts months at midnight where the collector is', function (string $utc, string $timeZone, int $ago, string $month, string $startsAt): void {
    $start = calendar_at($utc, $timeZone)->startOfMonth($ago);

    expect($start->format('Y-m'))->toBe($month)
        ->and($start->utc()->toDateTimeString())->toBe($startsAt);
})->with([
    'this month' => ['2026-12-31 12:00:00', 'UTC', 0, '2026-12', '2026-12-01 00:00:00'],
    'last month, on a 31st' => ['2026-12-31 12:00:00', 'UTC', 1, '2026-11', '2026-11-01 00:00:00'],
    'last year' => ['2027-01-01 12:00:00', 'UTC', 1, '2026-12', '2026-12-01 00:00:00'],
    'still last year behind UTC' => ['2027-01-01 02:30:00', 'America/Sao_Paulo', 0, '2026-12', '2026-12-01 03:00:00'],
    'already next year ahead of UTC' => ['2026-12-31 15:30:00', 'Asia/Tokyo', 0, '2027-01', '2026-12-31 15:00:00'],
]);

it('gives the first anniversary of a moment', function (string $addedAt, string $timeZone, string $date): void {
    expect(calendar_at('2028-06-01 12:00:00', $timeZone)->firstAnniversary(CarbonImmutable::parse($addedAt, 'UTC')))
        ->toBe($date);
})->with([
    'an ordinary day' => ['2027-12-31 12:00:00', 'UTC', '2028-12-31'],
    'the day before, behind UTC' => ['2027-12-31 02:30:00', 'America/Sao_Paulo', '2028-12-30'],
    'the day after, ahead of UTC' => ['2027-12-30 15:30:00', 'Asia/Tokyo', '2028-12-31'],
    'February 29' => ['2028-02-29 12:00:00', 'UTC', '2029-02-28'],
    'February 28 before a leap year' => ['2027-02-28 12:00:00', 'UTC', '2028-02-28'],
]);

it('counts today as the first of the next days', function (): void {
    $days = calendar_at('2026-12-31 12:00:00')->nextDays(30);

    expect($days)->toHaveCount(30)
        ->and($days[0])->toBe('2026-12-31')
        ->and($days[29])->toBe('2027-01-29');
});
