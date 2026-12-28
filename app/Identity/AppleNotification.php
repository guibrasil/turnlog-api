<?php

declare(strict_types=1);

namespace App\Identity;

use App\Enums\AppleEvent;
use Illuminate\Support\Carbon;
use stdClass;

/**
 * Something a collector did with their Apple Account, as told by Apple.
 */
final readonly class AppleNotification
{
    /** Any time above this is in milliseconds: in seconds, it is the year 5138. */
    private const int LARGEST_SECONDS = 99_999_999_999;

    public function __construct(
        public AppleEvent $event,
        public string $userId,
        public Carbon $happenedAt,
    ) {}

    /** Returns null when the claims are not a notification. */
    public static function from(stdClass $claims): ?self
    {
        // Apple's page shows an object. Text with JSON is accepted too.
        $event = $claims->events ?? null;
        $event = is_string($event) ? json_decode($event) : $event;

        $type = $event->type ?? null;
        $userId = $event->sub ?? null;
        $time = $event->event_time ?? $claims->iat ?? null;

        if (! is_string($type) || ! is_string($userId) || ! is_int($time)) {
            return null;
        }

        return new self(
            event: AppleEvent::fromType($type),
            userId: $userId,
            happenedAt: Carbon::createFromTimestamp($time > self::LARGEST_SECONDS ? intdiv($time, 1000) : $time),
        );
    }
}
