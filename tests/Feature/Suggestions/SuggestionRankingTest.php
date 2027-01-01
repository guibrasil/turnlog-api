<?php

declare(strict_types=1);

use App\Enums\Mood;
use App\Enums\Season;
use App\Enums\Weather;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\User;
use App\Services\ChristmasRecords;
use App\Services\RecentPlays;
use App\Services\SuggestionCandidate;
use App\Services\SuggestionMoment;
use App\Services\SuggestionSounds;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Luck is always less than this. */
const MOST_LUCK = 10;

beforeEach(function (): void {
    // A Wednesday.
    $this->travelTo('2026-12-30 20:30:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->collection = Collection::factory()->for($this->user)->create();
});

function useLuck(int $seed): void
{
    app()->instance(Randomizer::class, new Randomizer(new Mt19937($seed)));
}

/** The points of a record, without luck. */
function points(CollectionItem $item, SuggestionMoment $moment = new SuggestionMoment): int
{
    return (new SuggestionCandidate(
        item: $item->newQuery()->withMax('plays', 'played_at')->findOrFail($item->id),
        moment: $moment,
        sounds: new SuggestionSounds,
        recent: RecentPlays::of($item->collection),
        christmas: new ChristmasRecords,
    ))->points();
}

/**
 * The names of the records, best first.
 *
 * @param  array<string, CollectionItem>  $items
 * @param  array<string, mixed>  $moment
 * @return list<string>
 */
function ranked(array $items, array $moment): array
{
    $names = array_flip(array_map(fn (CollectionItem $item): int => $item->id, $items));

    return array_map(fn (int $id): string => $names[$id], suggestedIds($moment));
}

describe('a relaxed, rainy winter evening', function (): void {
    beforeEach(function (): void {
        $this->items = [
            'hard rock' => suggestible($this->collection, ['styles' => ['Hard Rock']]),
            'same artist' => suggestible($this->collection, ['artist' => 'Clara Vance', 'styles' => ['Downtempo']]),
            'cool jazz' => suggestible($this->collection, ['styles' => ['Cool Jazz']], ['2026-12-20 20:00:00']),
            'ambient' => suggestible($this->collection, ['styles' => ['Ambient']], ['2026-08-14 20:00:00']),
        ];
        $this->yesterday = suggestible($this->collection, ['artist' => 'Clara Vance', 'styles' => ['Downtempo']], ['2026-12-29 20:00:00']);
        // Old plays, so that only the one of yesterday says what to avoid.
        suggestible($this->collection, ['styles' => ['Polka']], ['2026-12-29 10:00:00', '2026-12-29 11:00:00']);
    });

    it('gives the points of the plan', function (): void {
        $moment = new SuggestionMoment(Mood::Relax, Weather::Rain, Season::Winter, '2026-12-30', '20:30');

        expect(array_map(fn (CollectionItem $item): int => points($item, $moment), $this->items))->toBe([
            'hard rock' => 90,
            'same artist' => 222,
            'cool jazz' => 282,
            'ambient' => 344,
        ]);
    });

    it('has the same order with any luck', function (int $seed): void {
        useLuck($seed);

        expect(array_slice(ranked([...$this->items, 'yesterday' => $this->yesterday], [
            'mood' => 'relax', 'weather' => 'rain', 'season' => 'winter', 'local_date' => '2026-12-30', 'local_time' => '20:30',
        ]), 0, 3))->toBe(['ambient', 'cool jazz', 'same artist']);
    })->with(range(1, 10));
});

it('gives the points of the plan on a clear summer Saturday afternoon', function (): void {
    $moment = new SuggestionMoment(null, Weather::Clear, Season::Summer, '2027-01-02', '15:00');

    expect(points(suggestible($this->collection, ['styles' => ['Reggae']]), $moment))->toBe(104)
        ->and(points(suggestible($this->collection, ['styles' => ['Modern Classical']]), $moment))->toBe(90);

    $funk = suggestible($this->collection, ['styles' => ['Funk']], ['2026-08-30 12:00:00']);
    $ambient = suggestible($this->collection, ['styles' => ['Ambient']], ['2026-11-20 12:00:00']);
    foreach (range(1, 3) as $ignored) {
        suggestible($this->collection, [], ['2026-12-29 12:00:00']);
    }

    expect(points($funk, $moment))->toBe(103)->and(points($ambient, $moment))->toBe(60);
});

describe('mood', function (): void {
    it('counts more than everything else together', function (): void {
        $moment = new SuggestionMoment(Mood::Dance, Weather::Clear, Season::Summer, '2027-01-03', '10:00');
        $worst = suggestible($this->collection, ['styles' => ['Techno']], [now()->toDateTimeString()]);
        $best = suggestible($this->collection, ['styles' => ['Soul', 'Reggae']]);

        expect(points($worst, $moment))->toBe(120)
            ->and(points($best, $moment))->toBe(105)
            ->and(points($worst, $moment) - points($best, $moment))->toBeGreaterThan(MOST_LUCK);
    });

    it('comes first even when the only match was played just now', function (int $seed): void {
        useLuck($seed);
        $match = suggestible($this->collection, ['styles' => ['Techno']], [now()->toDateTimeString()]);
        foreach (range(1, 6) as $ignored) {
            suggestible($this->collection, ['styles' => ['Soul', 'Reggae']]);
        }

        expect(suggestedIds(['mood' => 'dance', 'weather' => 'clear', 'season' => 'summer', 'local_date' => '2027-01-03', 'local_time' => '10:00'])[0])
            ->toBe($match->id);
    })->with(range(1, 10));
});

describe('plays', function (): void {
    it('gives more points the longer ago the last play was', function (?string $playedAt, int $points): void {
        $item = suggestible($this->collection, [], $playedAt === null ? [] : [$playedAt]);
        foreach (range(1, 3) as $ignored) {
            suggestible($this->collection, [], ['2026-12-30 20:30:00']);
        }

        expect(points($item))->toBe($points);
    })->with([
        'no plays' => [null, 90],
        '90 days' => ['2026-10-01 20:30:00', 90],
        'just under 90 days' => ['2026-10-01 20:30:01', 60],
        '30 days' => ['2026-11-30 20:30:00', 60],
        'just under 30 days' => ['2026-11-30 20:30:01', 30],
        '7 days' => ['2026-12-23 20:30:00', 30],
        'just under 7 days' => ['2026-12-23 20:30:01', 0],
    ]);

    it('counts more than weather, time, season and day together', function (int $seed): void {
        useLuck($seed);
        $suits = suggestible($this->collection, ['styles' => ['Bossa Nova']], ['2026-10-15 10:00:00']);
        foreach (range(1, 3) as $ignored) {
            suggestible($this->collection, ['artist' => 'Someone'], ['2026-12-30 10:00:00']);
        }
        $rested = suggestible($this->collection, ['styles' => ['Polka']]);

        expect(array_slice(suggestedIds([
            'weather' => 'clear', 'season' => 'spring', 'local_date' => '2027-01-03', 'local_time' => '10:00',
        ]), 0, 2))->toBe([$rested->id, $suits->id]);
    })->with(range(1, 10));

    it('puts a record behind the others once it is played', function (): void {
        $items = [suggestible($this->collection), suggestible($this->collection), suggestible($this->collection)];

        $this->postJson("/api/v1/collection/items/{$items[1]->id}/plays", ['idempotency_key' => fake()->uuid()])->assertCreated();

        expect(suggestedIds()[2])->toBe($items[1]->id);
    });
});

describe('recent artists and styles', function (): void {
    it('avoids those of the last 3 plays', function (array $release, int $points): void {
        suggestible($this->collection, ['artist' => 'Fourth', 'styles' => ['Fourth Style']], ['2026-12-26 10:00:00']);
        suggestible($this->collection, ['artist' => 'Third', 'styles' => ['Third Style']], ['2026-12-27 10:00:00']);
        suggestible($this->collection, ['artist' => 'Second'], ['2026-12-28 10:00:00']);
        suggestible($this->collection, ['artist' => 'First', 'styles' => ['First Style']], ['2026-12-29 10:00:00']);

        expect(points(suggestible($this->collection, $release)))->toBe($points);
    })->with([
        'neither' => [['artist' => 'New', 'styles' => ['New Style']], 90],
        'artist' => [['artist' => 'Third'], 30],
        'artist in capitals' => [['artist' => 'THIRD'], 30],
        'style' => [['artist' => 'New', 'styles' => ['New Style', 'Third Style']], 30],
        'both' => [['artist' => 'First', 'styles' => ['First Style', 'Third Style']], -30],
        'from the fourth play' => [['artist' => 'Fourth', 'styles' => ['Fourth Style']], 90],
    ]);

    it('looks at plays, not records', function (): void {
        suggestible($this->collection, ['artist' => 'Before'], ['2026-12-28 10:00:00']);
        suggestible($this->collection, ['artist' => 'Often'], ['2026-12-29 10:00:00', '2026-12-29 11:00:00', '2026-12-29 12:00:00']);

        expect(points(suggestible($this->collection, ['artist' => 'Before'])))->toBe(90);
    });

    it('ignores names that are not an artist', function (string $artist): void {
        suggestible($this->collection, ['artist' => $artist], ['2026-12-29 10:00:00']);

        expect(points(suggestible($this->collection, ['artist' => $artist])))->toBe(90);
    })->with(['Various', 'Unknown Artist', '']);

    it('ignores the plays of other collectors', function (): void {
        suggestible(Collection::factory()->create(), ['artist' => 'Shared'], ['2026-12-29 10:00:00']);

        expect(points(suggestible($this->collection, ['artist' => 'Shared'])))->toBe(90);
    });

    it('suggests them only after every other good match', function (int $seed): void {
        useLuck($seed);
        suggestible($this->collection, ['artist' => 'Recent', 'styles' => ['Dub']], [
            '2026-12-27 10:00:00', '2026-12-28 10:00:00', '2026-12-29 10:00:00',
        ]);
        $recent = [
            suggestible($this->collection, ['artist' => 'Recent'])->id,
            suggestible($this->collection, ['styles' => ['Dub']])->id,
        ];
        foreach (range(1, 5) as $ignored) {
            suggestible($this->collection, ['styles' => ['Polka']], ['2026-11-25 10:00:00']);
        }

        expect(array_intersect(suggestedIds(['weather' => 'clear', 'local_time' => '23:00']), $recent))->toBe([]);
    })->with(range(1, 10));
});

describe('the smallest nudges', function (): void {
    it('give the season and the day less than the weather or the time alone', function (): void {
        $points = fn (SuggestionMoment $moment): int => points(suggestible($this->collection, ['styles' => ['Soul', 'Folk']]), $moment) - 90;

        expect($points(new SuggestionMoment(weather: Weather::Clear)))->toBe(6)
            ->and($points(new SuggestionMoment(localTime: '10:00')))->toBe(6)
            ->and($points(new SuggestionMoment(season: Season::Autumn)))->toBe(2)
            ->and($points(new SuggestionMoment(localDate: '2027-01-03')))->toBe(1);
    });

    it('give a Christmas record as much as the season, only in December', function (): void {
        $item = suggestible($this->collection, ['styles' => ['Holiday']]);

        expect(points($item, new SuggestionMoment(localDate: '2026-12-23')))->toBe(92)
            ->and(points($item, new SuggestionMoment(localDate: '2026-11-25')))->toBe(90);
    });

    it('help, without always deciding', function (): void {
        $reggae = suggestible($this->collection, ['styles' => ['Reggae']]);
        suggestible($this->collection, ['styles' => ['Polka']]);

        $wins = 0;
        foreach (range(1, 50) as $seed) {
            useLuck($seed);
            $wins += (int) (suggestedIds(['season' => 'summer'])[0] === $reggae->id);
        }

        expect($wins)->toBeGreaterThan(25)->toBeLessThan(45);
    });
});

it('brings other records with other luck, and the same with the same', function (): void {
    foreach (range(1, 30) as $ignored) {
        suggestible($this->collection);
    }
    $withLuck = function (int $seed): array {
        useLuck($seed);

        return suggestedIds();
    };

    expect($withLuck(1))->toBe($withLuck(1))->not->toBe($withLuck(2));
});
