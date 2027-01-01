<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo('2026-07-15 12:00:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->collection = Collection::factory()->for($this->user)->create();
});

/**
 * @param  array<string, mixed>  $release
 * @param  list<string>  $plays
 * @return list<int> Their ids. Each has another artist, unless the release says which.
 */
function suggestibles(int $count, array $release = [], array $plays = []): array
{
    return array_map(
        fn (int $number): int => suggestible(test()->collection, ['artist' => "Artist {$number} ".fake()->unique()->uuid(), ...$release], $plays)->id,
        range(1, $count),
    );
}

dataset('luck', range(1, 15));

it('never repeats a record', function (int $seed): void {
    useLuck($seed);
    suggestibles(12);

    expect(array_unique(suggestedIds()))->toHaveCount(5);
})->with('luck');

describe('artists', function (): void {
    it('has none twice while others are available, even when they suit the mood better', function (int $seed): void {
        useLuck($seed);
        $favorite = suggestibles(6, ['artist' => 'Favorite', 'styles' => ['Disco']]);
        suggestibles(4, ['styles' => ['Polka']]);

        $ids = suggestedIds(['mood' => 'dance']);

        expect(array_intersect($ids, $favorite))->toHaveCount(1)
            ->and($ids[0])->toBeIn($favorite);
    })->with('luck');

    it('repeats them when the others run out', function (int $seed): void {
        useLuck($seed);
        $favorite = suggestibles(6, ['artist' => 'Favorite']);
        $others = suggestibles(2);

        $ids = suggestedIds();

        expect(array_intersect($ids, $favorite))->toHaveCount(3)
            ->and(array_intersect($ids, $others))->toHaveCount(2);
    })->with('luck');

    it('does not treat two compilations as the same artist', function (): void {
        $compilations = suggestibles(5, ['artist' => 'Various', 'styles' => ['Disco']]);
        suggestibles(5, ['styles' => ['Polka']]);

        expect(array_diff(suggestedIds(['mood' => 'dance']), $compilations))->toBe([]);
    });
});

describe('two pressings of one album', function (): void {
    dataset('pressings', [
        'same master' => [['master_id' => 77, 'title' => 'One'], ['master_id' => 77, 'title' => 'One (Remastered)']],
        'no master' => [['title' => 'One'], ['title' => 'ONE']],
        'one without master' => [['master_id' => 77, 'title' => 'One'], ['title' => 'One']],
    ]);

    it('are not suggested together while there are other records', function (array $first, array $second): void {
        foreach (range(1, 15) as $seed) {
            useLuck($seed);
            // Compilations, because the rule about artists covers the others.
            $pressings = [
                ...suggestibles(1, ['artist' => 'Various', 'styles' => ['Disco'], ...$first]),
                ...suggestibles(1, ['artist' => 'Various', 'styles' => ['Disco'], ...$second]),
            ];
            suggestibles(5, ['artist' => 'Single Artist', 'styles' => ['Polka']]);

            expect(array_intersect(suggestedIds(['mood' => 'dance']), $pressings))->toHaveCount(1);
            $this->collection->items()->delete();
        }
    })->with('pressings');

    it('come together, with the second one last, when nothing else is left', function (array $first, array $second): void {
        $pressings = [
            ...suggestibles(1, ['artist' => 'Various', 'styles' => ['Disco'], ...$first]),
            ...suggestibles(1, ['artist' => 'Various', 'styles' => ['Disco'], ...$second]),
        ];
        [$other] = suggestibles(1, ['styles' => ['Polka']]);

        $ids = suggestedIds(['mood' => 'dance']);

        expect($ids)->toHaveCount(3)->and($ids[1])->toBe($other)->and($ids[2])->toBeIn($pressings);
    })->with('pressings');

    it('are different albums when their masters differ', function (): void {
        $ids = [
            ...suggestibles(1, ['artist' => 'Band', 'title' => 'Band', 'master_id' => 1, 'styles' => ['Disco']]),
            ...suggestibles(1, ['artist' => 'Band', 'title' => 'Band', 'master_id' => 2, 'styles' => ['Disco']]),
        ];
        suggestibles(1, ['styles' => ['Polka']]);

        expect(array_slice(suggestedIds(['mood' => 'dance']), 0, 2))->toEqualCanonicalizing($ids);
    });

    it('moves the other one to the end when one is excluded', function (): void {
        [$excluded] = suggestibles(1, ['artist' => 'Band', 'title' => 'One', 'styles' => ['Disco']]);
        [$pressing] = suggestibles(1, ['artist' => 'Band', 'title' => 'One', 'styles' => ['Disco']]);
        suggestibles(3, ['styles' => ['Polka']]);

        $ids = suggestedIds(['mood' => 'dance', 'exclude_item_ids' => [$excluded]]);
        expect($ids)->toHaveCount(4)->and($ids[3])->toBe($pressing);

        suggestibles(3, ['styles' => ['Polka']]);
        expect(suggestedIds(['mood' => 'dance', 'exclude_item_ids' => [$excluded]]))->not->toContain($pressing);
    });
});

describe('the surprise', function (): void {
    it('comes last and can be a record that does not suit the weather', function (): void {
        $suits = suggestibles(8, ['styles' => ['Reggae']]);
        suggestibles(8, ['styles' => ['Polka']]);

        $surprises = 0;
        foreach (range(1, 40) as $seed) {
            useLuck($seed);
            $ids = suggestedIds(['weather' => 'clear', 'local_time' => '15:00']);

            expect(array_diff(array_slice($ids, 0, 4), $suits))->toBe([]);
            $surprises += in_array($ids[4], $suits, true) ? 0 : 1;
        }

        expect($surprises)->toBeGreaterThan(10)->toBeLessThan(40);
    });

    it('keeps the mood while another record suits it', function (int $seed): void {
        useLuck($seed);
        $suits = suggestibles(5, ['styles' => ['Techno']]);
        suggestibles(10, ['styles' => ['Polka']]);

        expect(array_diff(suggestedIds(['mood' => 'dance']), $suits))->toBe([]);
    })->with('luck');

    it('prefers a record without plays, then one that has rested', function (array $plays, int $seed): void {
        useLuck($seed);
        $best = suggestibles(4, ['styles' => ['Reggae']], $plays);
        $rested = suggestibles(1, [], $plays);
        suggestibles(10, [], ['2026-06-10 10:00:00']);

        expect(suggestedIds(['weather' => 'clear']))->toEqualCanonicalizing([...$best, ...$rested]);
    })->with([
        'no plays' => [[]],
        'rested' => [['2026-01-10 10:00:00']],
    ], 'luck');

    it('avoids recent artists and styles', function (int $seed): void {
        useLuck($seed);
        suggestibles(1, ['artist' => 'Recent', 'styles' => ['Dub']], ['2026-07-14 10:00:00', '2026-07-14 11:00:00', '2026-07-14 12:00:00']);
        $recent = [...suggestibles(5, ['artist' => 'Recent']), ...suggestibles(5, ['styles' => ['Dub']])];
        suggestibles(5, [], ['2026-05-20 10:00:00']);

        expect(array_intersect(suggestedIds(), $recent))->toBe([]);
    })->with('luck');

    it('is not needed for 5 records or fewer', function (int $seed): void {
        useLuck($seed);
        $items = [
            ...suggestibles(1, ['styles' => ['Disco']]),
            ...suggestibles(1),
            ...suggestibles(1, [], ['2026-05-20 10:00:00']),
            ...suggestibles(1, [], ['2026-07-01 10:00:00']),
            ...suggestibles(1, [], ['2026-07-14 10:00:00']),
        ];

        expect(suggestedIds(['mood' => 'dance']))->toBe($items);
    })->with('luck');
});

it('shows different records until all have been seen', function (): void {
    $all = suggestibles(13);

    $first = suggestedIds();
    $second = suggestedIds(['exclude_item_ids' => $first]);
    $third = suggestions(['exclude_item_ids' => [...$first, ...$second]]);

    expect([...$first, ...$second, ...array_column(array_column($third['suggestions'], 'item'), 'id')])
        ->toEqualCanonicalizing($all)
        ->and($third['has_more'])->toBeFalse();
});
