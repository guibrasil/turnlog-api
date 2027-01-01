<?php

declare(strict_types=1);

use App\Enums\Mood;
use App\Enums\Season;
use App\Enums\TimeOfDay;
use App\Enums\Weather;
use App\Models\Collection;
use App\Models\User;

beforeEach(function (): void {
    $this->travelTo('2026-12-30 20:30:00');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->collection = Collection::factory()->for($this->user)->create();
});

/**
 * The reasons of a record with this sound, without the one about its plays.
 *
 * @param  array<string, mixed>  $release
 * @param  array<string, mixed>  $moment
 * @return list<array<string, string>>
 */
function soundReasons(array $release, array $moment): array
{
    return array_values(array_filter(
        reasonsFor(suggestible(test()->collection, $release), $moment),
        fn (array $reason): bool => $reason['code'] !== 'no_plays_logged',
    ));
}

describe('mood', function (): void {
    it('matches any of the styles, and names the first one', function (): void {
        expect(soundReasons(['genres' => ['Electronic'], 'styles' => ['Techno', 'Ambient', 'Downtempo']], ['mood' => 'relax']))
            ->toBe([['code' => 'mood', 'mood' => 'relax', 'sound' => 'Ambient']]);
    });

    it('uses the genre only when there are no styles', function (?array $styles, array $reasons): void {
        expect(soundReasons(['genres' => ['Jazz'], 'styles' => $styles], ['mood' => 'dinner']))->toBe($reasons);
    })->with([
        'none' => [[], [['code' => 'mood', 'mood' => 'dinner', 'sound' => 'Jazz']]],
        'never saved' => [null, [['code' => 'mood', 'mood' => 'dinner', 'sound' => 'Jazz']]],
        'another style' => [['Free Jazz'], []],
    ]);

    it('has no reason when nothing matches or no mood was sent', function (array $moment): void {
        expect(soundReasons(['genres' => ['Rock'], 'styles' => ['Hard Rock']], $moment))->toBe([]);
    })->with([[['mood' => 'relax']], [[]]]);
});

describe('weather and time of day', function (): void {
    it('gives one reason when the same style suits both', function (): void {
        expect(soundReasons(['styles' => ['Folk', 'Lounge', 'Ambient']], ['weather' => 'rain', 'local_time' => '20:30']))
            ->toBe([['code' => 'weather_and_time', 'weather' => 'rain', 'time_of_day' => 'evening', 'sound' => 'Ambient']]);
    });

    it('gives two reasons when different styles suit them', function (): void {
        expect(soundReasons(['styles' => ['Lounge', 'Folk']], ['weather' => 'rain', 'local_time' => '20:30']))->toBe([
            ['code' => 'weather', 'weather' => 'rain', 'sound' => 'Folk'],
            ['code' => 'time_of_day', 'time_of_day' => 'evening', 'sound' => 'Lounge'],
        ]);
    });

    it('never guesses the one that was not sent', function (array $moment, array $reasons): void {
        expect(soundReasons(['styles' => ['Ambient']], $moment))->toBe($reasons);
    })->with([
        'no time' => [['weather' => 'rain'], [['code' => 'weather', 'weather' => 'rain', 'sound' => 'Ambient']]],
        'no weather' => [['local_time' => '20:30'], [['code' => 'time_of_day', 'time_of_day' => 'evening', 'sound' => 'Ambient']]],
        'neither' => [[], []],
    ]);

    it('knows where each part of the day starts and ends', function (string $time, TimeOfDay $expected): void {
        expect(TimeOfDay::at($time))->toBe($expected);
    })->with([
        ['04:59', TimeOfDay::Night],
        ['05:00', TimeOfDay::Morning],
        ['11:59', TimeOfDay::Morning],
        ['12:00', TimeOfDay::Afternoon],
        ['16:59', TimeOfDay::Afternoon],
        ['17:00', TimeOfDay::Evening],
        ['21:59', TimeOfDay::Evening],
        ['22:00', TimeOfDay::Night],
        ['00:00', TimeOfDay::Night],
    ]);
});

it('uses only the season that was sent', function (array $moment, array $reasons): void {
    expect(soundReasons(['styles' => ['Reggae']], $moment))->toBe($reasons);
})->with([
    'summer in December' => [
        ['season' => 'summer', 'local_date' => '2026-12-30'],
        [['code' => 'season', 'season' => 'summer', 'sound' => 'Reggae']],
    ],
    'winter' => [['season' => 'winter'], []],
    'only a date in June' => [['local_date' => '2026-06-30'], []],
]);

it('uses the day of the week of the local date', function (array $moment, array $reasons): void {
    expect(soundReasons(['styles' => ['Soul', 'Disco']], $moment))->toBe($reasons);
})->with([
    'Friday' => [['local_date' => '2027-01-01'], [['code' => 'day_of_week', 'day' => 'friday', 'sound' => 'Disco']]],
    'Saturday' => [['local_date' => '2027-01-02'], [['code' => 'day_of_week', 'day' => 'saturday', 'sound' => 'Disco']]],
    'Sunday' => [['local_date' => '2027-01-03'], [['code' => 'day_of_week', 'day' => 'sunday', 'sound' => 'Soul']]],
    'Monday' => [['local_date' => '2027-01-04'], []],
]);

it('never takes the day of the week from the server', function (): void {
    $this->travelTo('2027-01-03 12:00:00');

    expect(soundReasons(['styles' => ['Soul']], []))->toBe([]);
});

it('gives the reasons in order of importance', function (): void {
    $moment = ['mood' => 'relax', 'weather' => 'snow', 'local_time' => '08:00', 'season' => 'spring', 'local_date' => '2027-01-03'];
    $item = suggestible($this->collection, ['styles' => ['Folk']], ['2026-10-01 10:00:00']);

    expect(array_column(reasonsFor($item, $moment), 'code'))
        ->toBe(['mood', 'not_played_since', 'weather_and_time', 'season', 'day_of_week']);
});

it('has no reasons about the sound of a record without genres or styles', function (?array $none): void {
    $moment = ['mood' => 'relax', 'weather' => 'rain', 'local_time' => '20:30', 'season' => 'winter', 'local_date' => '2027-01-03'];

    expect(soundReasons(['genres' => $none, 'styles' => $none], $moment))->toBe([]);
})->with([[null], [[]]]);

it('has a list for every mood, weather, time of day and season', function (string $list, array $cases): void {
    expect(array_keys(config("suggestions.{$list}")))->toBe(array_column($cases, 'value'));
})->with([
    ['mood', Mood::cases()],
    ['weather', Weather::cases()],
    ['time_of_day', TimeOfDay::cases()],
    ['season', Season::cases()],
]);

it('names each style once in a list', function (): void {
    $lists = collect(config('suggestions'))->except('mood')->collapse()->all();

    foreach ([...$lists, ...array_column(config('suggestions.mood'), 'styles')] as $styles) {
        expect($styles)->not->toBeEmpty()->toBe(array_values(array_unique($styles)));
    }
});
