<?php

declare(strict_types=1);

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Release;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/** @param array<string, mixed> $release */
function saveToList(string $list, User $user, array $release = [], ?string $addedAt = null): CollectionItem|WishlistItem
{
    $parent = $list === 'collection'
        ? Collection::firstOrCreate(['user_id' => $user->id])
        : Wishlist::firstOrCreate(['user_id' => $user->id]);
    $item = $parent->items()->make(['release_id' => Release::factory()->create($release)->id]);
    $item->created_at = $addedAt ?? now();
    $item->save();

    return $item;
}

/** @return array<int, string> */
function titlesFound(string $list, string $search): array
{
    return test()->getJson("/api/v1/{$list}?sort=title&q=".rawurlencode($search))
        ->assertOk()
        ->json('data.*.release.title');
}

dataset('lists', ['collection', 'wishlist']);

it('returns exactly the contract', function (string $list): void {
    $item = saveToList($list, $this->user, [
        'discogs_id' => 249504,
        'master_id' => 5460,
        'title' => 'London Calling',
        'artist' => 'The Clash',
        'year' => 1979,
        'cover_url' => 'https://example.com/cover.jpg',
        'label' => 'CBS',
        'catalog_number' => 'CLASH 3',
        'country' => 'UK',
        'format' => 'Vinyl, LP, Album',
        'genres' => ['Rock'],
        'styles' => ['Punk'],
    ], addedAt: '2026-12-27 10:00:00');

    $this->getJson("/api/v1/{$list}?sort=artist")->assertOk()->assertExactJson([
        'data' => [[
            'id' => $item->id,
            'added_at' => '2026-12-27T10:00:00Z',
            'section' => 'C',
            'release' => [
                'id' => 249504,
                'master_id' => 5460,
                'title' => 'London Calling',
                'artist' => 'The Clash',
                'year' => 1979,
                'cover_url' => 'https://example.com/cover.jpg',
                'label' => 'CBS',
                'catalog_number' => 'CLASH 3',
                'country' => 'UK',
                'format' => 'Vinyl, LP, Album',
                'genres' => ['Rock'],
                'styles' => ['Punk'],
            ],
        ]],
        'meta' => ['page' => 1, 'pages' => 1, 'per_page' => 50, 'total' => 1],
    ]);
})->with('lists');

it('returns every field when the details are unknown', function (string $list): void {
    saveToList($list, $this->user, ['year' => null, 'cover_url' => null]);

    $release = $this->getJson("/api/v1/{$list}")->assertOk()->json('data.0.release');

    expect($release)
        ->toHaveKeys(['master_id', 'year', 'cover_url', 'label', 'catalog_number', 'country', 'format'])
        ->label->toBeNull()
        ->genres->toBe([])
        ->styles->toBe([]);
})->with('lists');

it('sorts by artist without the article, with other names last', function (string $list): void {
    foreach (['2Pac', 'Édith Piaf', 'The Cure', 'björk', 'A Tribe Called Quest', 'Zappa', 'The The'] as $artist) {
        saveToList($list, $this->user, ['artist' => $artist]);
    }

    $response = $this->getJson("/api/v1/{$list}?sort=artist")->assertOk();
    expect($response->json('data.*.release.artist'))
        ->toBe(['björk', 'The Cure', 'Édith Piaf', 'The The', 'A Tribe Called Quest', 'Zappa', '2Pac'])
        ->and($response->json('data.*.section'))->toBe(['B', 'C', 'E', 'T', 'T', 'Z', '#']);

    $response = $this->getJson("/api/v1/{$list}?sort=artist&order=desc")->assertOk();
    expect($response->json('data.*.section'))->toBe(['Z', 'T', 'T', 'E', 'C', 'B', '#']);
})->with('lists');

it('sorts by title with the article', function (string $list): void {
    foreach (['zebra', '1999', 'Équateur', 'The Wall', 'Aja'] as $title) {
        saveToList($list, $this->user, ['title' => $title]);
    }

    $response = $this->getJson("/api/v1/{$list}?sort=title")->assertOk();

    expect($response->json('data.*.release.title'))->toBe(['Aja', 'Équateur', 'The Wall', 'zebra', '1999'])
        ->and($response->json('data.*.section'))->toBe(['A', 'E', 'T', 'Z', '#']);
})->with('lists');

it('sorts by year in decades, with unknown years last', function (string $list): void {
    foreach ([null, 1979, 2003, 1970] as $year) {
        saveToList($list, $this->user, ['year' => $year]);
    }

    $response = $this->getJson("/api/v1/{$list}?sort=year")->assertOk();
    expect($response->json('data.*.release.year'))->toBe([1970, 1979, 2003, null])
        ->and($response->json('data.*.section'))->toBe(['1970s', '1970s', '2000s', 'Unknown']);

    $response = $this->getJson("/api/v1/{$list}?sort=year&order=desc")->assertOk();
    expect($response->json('data.*.release.year'))->toBe([2003, 1979, 1970, null]);
})->with('lists');

it('has empty sections when sorted by date added', function (string $list): void {
    saveToList($list, $this->user);

    $this->getJson("/api/v1/{$list}")->assertOk()->assertJsonPath('data.0.section', '');
})->with('lists');

it('returns pages of 50 without repeating or skipping records', function (string $list, string $sort): void {
    foreach (range(1, 101) as $ignored) {
        saveToList($list, $this->user, ['artist' => 'Same', 'title' => 'Same', 'year' => 1979], '2026-12-27 10:00:00');
    }

    $pages = collect([1, 2, 3])->map(
        fn (int $page): array => $this->getJson("/api/v1/{$list}?sort={$sort}&page={$page}")
            ->assertOk()
            ->assertJsonPath('meta', ['page' => $page, 'pages' => 3, 'per_page' => 50, 'total' => 101])
            ->json('data.*.id'),
    );

    expect($pages->map(fn (array $ids): int => count($ids))->all())->toBe([50, 50, 1])
        ->and($pages->flatten()->unique())->toHaveCount(101);
})->with('lists')->with(['added_at', 'artist', 'title', 'year']);

it('never shows the records of another collector', function (string $list): void {
    saveToList($list, User::factory()->create(), ['artist' => 'The Clash']);

    foreach (['', '?q=clash', '?sort=artist'] as $query) {
        $this->getJson("/api/v1/{$list}{$query}")
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta', ['page' => 1, 'pages' => 1, 'per_page' => 50, 'total' => 0]);
    }
})->with('lists');

it('finds a record by words from the title and the artist', function (string $list, string $search): void {
    saveToList($list, $this->user, ['artist' => 'Radiohead', 'title' => 'OK Computer']);
    saveToList($list, $this->user, ['artist' => 'Radiohead', 'title' => 'Kid A']);
    saveToList($list, $this->user, ['artist' => 'Kraftwerk', 'title' => 'Computer World']);

    expect(titlesFound($list, $search))->toBe(['OK Computer']);
})->with('lists')->with([
    'artist first' => 'radiohead ok computer',
    'any order' => 'computer radiohead ok',
    'parts of words' => 'comp radioh',
    'extra spaces' => "  radiohead \t  ok\u{00A0}computer ",
    'repeated words' => 'ok radiohead OK ok',
]);

it('finds nothing when one of the words is missing', function (string $list): void {
    saveToList($list, $this->user, ['artist' => 'Radiohead', 'title' => 'OK Computer']);

    expect(titlesFound($list, 'radiohead ok amnesiac'))->toBe([]);
})->with('lists');

it('treats special characters as ordinary ones', function (string $list, string $search, string $title): void {
    foreach (['100% Live', '100 Live', 'Snake_Case', 'Snake Case', 'Help!', 'Help', 'AC\DC', 'ACDC'] as $saved) {
        saveToList($list, $this->user, ['artist' => 'Someone', 'title' => $saved]);
    }

    expect(titlesFound($list, $search))->toBe([$title]);
})->with('lists')->with([
    ['%', '100% Live'],
    ['live 100%', '100% Live'],
    ['_', 'Snake_Case'],
    ['snake_case', 'Snake_Case'],
    ['!', 'Help!'],
    ['help!', 'Help!'],
    ['\\', 'AC\DC'],
    ['ac\dc', 'AC\DC'],
]);

it('ignores accents and capitals in a search', function (string $list, string $search): void {
    saveToList($list, $this->user, ['artist' => 'Björk', 'title' => 'Début']);
    saveToList($list, $this->user, ['artist' => 'BJÖRK', 'title' => 'DÉBUT LIVE']);
    saveToList($list, $this->user, ['artist' => 'Blur', 'title' => 'Parklife']);

    expect(titlesFound($list, $search))->toBe(['Début', 'DÉBUT LIVE']);
})->with('lists')->with(['bjork', 'björk', 'BJÖRK', "bjo\u{0308}rk", 'debut björk', 'DÉBUT']);

it('finds letters that are more than an accent', function (string $list, string $search, string $artist): void {
    foreach (['Łąki Łan', 'Die Ärzte', 'Großstadtgeflüster', 'Røyksopp', 'Sigur Rós', 'Mötley Crüe'] as $saved) {
        saveToList($list, $this->user, ['artist' => $saved, 'title' => $saved]);
    }

    expect(titlesFound($list, $search))->toBe([$artist]);
})->with('lists')->with([
    ['Łąki', 'Łąki Łan'], ['ŁĄKI', 'Łąki Łan'], ['laki lan', 'Łąki Łan'],
    ['ärzte', 'Die Ärzte'], ['ARZTE', 'Die Ärzte'],
    ['großstadt', 'Großstadtgeflüster'], ['GROSSSTADT', 'Großstadtgeflüster'],
    ['RØYK', 'Røyksopp'], ['royksopp', 'Røyksopp'],
    ['SIGUR RÓS', 'Sigur Rós'], ['motley crue', 'Mötley Crüe'],
]);

it('finds an accent in the artist and in the title', function (string $list, string $search): void {
    saveToList($list, $this->user, ['artist' => 'Björk', 'title' => 'Artist']);
    saveToList($list, $this->user, ['artist' => 'BJORK', 'title' => 'Artist in capitals']);
    saveToList($list, $this->user, ['artist' => 'Someone', 'title' => 'The Björk Songbook']);
    saveToList($list, $this->user, ['artist' => "Bjo\u{0308}rk", 'title' => 'Two characters']);

    expect(titlesFound($list, $search))->toContain('Artist', 'The Björk Songbook', 'Two characters');
})->with('lists')->with(['BJÖRK', 'björk', 'bjork', "BJO\u{0308}RK"]);

it('sorts unusual names the same on every database', function (string $list): void {
    $sorted = [
        'A Ha', 'A-ha', 'AC DC', 'AC/DC', 'ACDC', 'Aha', 'N Dour', "N'Dour", 'Ndo', 'NDour', 'O.A.R.', 'Oasis', 'Ólafur',
        '坂本龍一', '!!!', '10cc', '2Pac',
    ];
    foreach (array_reverse($sorted) as $title) {
        saveToList($list, $this->user, ['artist' => 'Someone', 'title' => $title]);
    }

    expect($this->getJson("/api/v1/{$list}?sort=title")->assertOk()->json('data.*.release.title'))->toBe($sorted);
})->with('lists');

it('finds names the way they are typed', function (string $list, string $search, string $title): void {
    saveToList($list, $this->user, ['artist' => 'The Clash', 'title' => 'Sandinista!']);
    saveToList($list, $this->user, ['artist' => '坂本龍一', 'title' => '千のナイフ']);
    saveToList($list, $this->user, ['artist' => 'Oasis', 'title' => "Don't Believe the Truth"]);

    expect(titlesFound($list, $search))->toBe([$title]);
})->with('lists')->with([
    'the article of an artist' => ['the clash', 'Sandinista!'],
    'Japanese' => ['坂本 ナイフ', '千のナイフ'],
    'curved apostrophe' => ['don’t', "Don't Believe the Truth"],
]);

it('finds nothing when the text is broken', function (string $list): void {
    saveToList($list, $this->user, ['title' => 'Parklife']);

    expect(titlesFound($list, "park\xFFlife"))->toBe([]);
})->with('lists');

it('keeps the order and the pages in a search', function (string $list): void {
    foreach (range(1, 60) as $number) {
        saveToList($list, $this->user, ['artist' => 'The Fall', 'title' => sprintf('Session %02d', $number)]);
        saveToList($list, $this->user, ['artist' => 'The Cure', 'title' => sprintf('Session %02d', $number)]);
    }

    $pages = collect([1, 2])->map(
        fn (int $page): array => $this->getJson("/api/v1/{$list}?sort=title&order=desc&q=session+fall&page={$page}")
            ->assertOk()
            ->assertJsonPath('meta', ['page' => $page, 'pages' => 2, 'per_page' => 50, 'total' => 60])
            ->json('data.*.release'),
    );

    $releases = $pages->flatten(1);
    $titles = array_map(fn (int $number): string => sprintf('Session %02d', $number), range(60, 1));

    expect($pages[0])->toHaveCount(50)
        ->and($releases->pluck('title')->all())->toBe($titles)
        ->and($releases->pluck('artist')->unique()->all())->toBe(['The Fall']);
})->with('lists');

it('answers a search with as many words as the limit allows', function (string $list): void {
    $letters = [...range('a', 'z'), ...range('0', '9'), ...mb_str_split('-.,&()/:;+=?#%')];
    saveToList($list, $this->user, ['title' => implode('', $letters)]);
    saveToList($list, $this->user, ['title' => 'Parklife']);

    $search = implode(' ', $letters);

    expect(mb_strlen($search))->toBe(99)
        ->and(titlesFound($list, $search))->toBe([implode('', $letters)]);
})->with('lists');

it('never searches for only a part of a word', function (string $list, string $search, array $titles): void {
    foreach (['アルバム1', '第1集', '100 Live', 'Alpha', '{Alpha}', 'Star☆Alpha'] as $title) {
        saveToList($list, $this->user, ['artist' => 'Someone', 'title' => $title]);
    }

    expect(titlesFound($list, $search))->toBe($titles);
})->with('lists')->with([
    'Japanese and a number' => ['アルバム1', ['アルバム1']],
    'a number inside Japanese' => ['第1集', ['第1集']],
    'Japanese and a letter' => ['椎名a', []],
    'a symbol and letters' => ['☆alpha', ['Star☆Alpha']],
    'braces' => ['{alpha}', ['{Alpha}']],
]);
