<?php

declare(strict_types=1);

use App\Discogs\DiscogsClient;
use App\Discogs\FakeDiscogsClient;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Play;
use App\Models\Release;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

const KEY = '6f9619ff-8b86-4d01-b42d-00c04fc964ff';

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->discogs = new FakeDiscogsClient;
    $this->app->instance(DiscogsClient::class, $this->discogs);
    $this->collection = Collection::factory()->for($this->user)->create();
    $this->travelTo('2027-01-01 20:30:00');
});

/** A record of the collector, whose tracks have these lengths. */
function recordLasting(string ...$durations): CollectionItem
{
    $tracklist = array_map(fn (string $duration): array => [
        'type_' => 'track', 'position' => '', 'title' => 'Track', 'duration' => $duration,
    ], $durations);

    return CollectionItem::factory()
        ->for(test()->collection)
        ->for(Release::factory()->state(['raw' => ['tracklist' => $tracklist]]))
        ->create();
}

function play(CollectionItem $item, mixed $key = KEY): TestResponse
{
    return test()->postJson("/api/v1/collection/items/{$item->id}/plays", ['idempotency_key' => $key]);
}

function undoPlay(CollectionItem $item, int $playId): TestResponse
{
    return test()->deleteJson("/api/v1/collection/items/{$item->id}/plays/{$playId}");
}

describe('POST /collection/items/{item}/plays', function (): void {
    it('saves that a record is being played now', function (): void {
        $item = recordLasting('3:19', '2:44');

        $response = play($item)->assertCreated();

        $play = Play::sole();
        $response->assertExactJson(['data' => [
            'id' => $play->id,
            'played_at' => '2027-01-01T20:30:00Z',
            'duration_seconds' => 363,
        ]]);
        expect($play->collection_item_id)->toBe($item->id)
            ->and($play->played_at->toIso8601ZuluString())->toBe('2027-01-01T20:30:00Z');
    });

    it('has no length when a track is missing one', function (): void {
        play(recordLasting('3:19', ''))->assertCreated()->assertJsonPath('data.duration_seconds', null);
    });

    it('has no length when Discogs sent no tracks', function (): void {
        $item = CollectionItem::factory()->for($this->collection)->create();

        play($item)->assertCreated()->assertJsonPath('data.duration_seconds', null);
    });

    it('never asks Discogs', function (): void {
        play(recordLasting('3:19'))->assertCreated();

        expect($this->discogs->getReleaseCalls())->toBe(0);
    });

    it('saves one play when the same request is sent twice', function (): void {
        $item = recordLasting('3:19');
        $first = play($item)->assertCreated();
        $this->travel(2)->minutes();

        play($item)->assertOk()->assertExactJson($first->json());

        expect(Play::count())->toBe(1);
    });

    it('treats a key in capitals as the same key', function (): void {
        $item = recordLasting('3:19');
        $first = play($item, Str::upper(KEY))->assertCreated();

        play($item, KEY)->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

        expect(Play::sole()->idempotency_key)->toBe(KEY);
    });

    it('saves a second play when the record is played again', function (): void {
        $item = recordLasting('3:19');
        play($item, (string) Str::uuid())->assertCreated();

        play($item, (string) Str::uuid())->assertCreated();

        expect(Play::count())->toBe(2);
    });

    it('saves a play on each record when two share a key', function (): void {
        $plays = [play(recordLasting('3:19')), play(recordLasting('2:44'))];

        expect($plays)->each(fn ($response) => $response->assertCreated())
            ->and(Play::count())->toBe(2);
    });

    it('ignores a date sent by the app', function (): void {
        $this->postJson('/api/v1/collection/items/'.recordLasting('3:19')->id.'/plays', [
            'idempotency_key' => KEY,
            'played_at' => '2020-01-01T00:00:00Z',
        ])->assertCreated()->assertJsonPath('data.played_at', '2027-01-01T20:30:00Z');
    });

    it('needs a valid key', function (mixed $key): void {
        play(recordLasting('3:19'), $key)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors(['idempotency_key'], 'error.fields');

        expect(Play::count())->toBe(0);
    })->with([
        'missing' => [null],
        'empty' => [''],
        'text' => ['abc'],
        'a number' => [5],
        'a list' => [[KEY]],
        'too long' => [KEY.'0'],
    ]);

    it('never saves a play on a record of another collector', function (): void {
        play(CollectionItem::factory()->create())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');

        expect(Play::count())->toBe(0);
    });

    it('returns 404 when the record is gone', function (): void {
        $item = recordLasting('3:19');
        $item->delete();

        play($item)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    });
});

it('needs a session to save a play', function (): void {
    $item = recordLasting('3:19');
    $this->app['auth']->forgetGuards();

    play($item)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

    expect(Play::count())->toBe(0);
});

describe('DELETE /collection/items/{item}/plays/{play}', function (): void {
    it('removes only that play', function (): void {
        $item = recordLasting('3:19');
        [$first, $second] = Play::factory()->count(2)->for($item)->create();
        $onAnotherRecord = Play::factory()->for(recordLasting('2:44'))->create();

        undoPlay($item, $second->id)->assertNoContent();

        expect(Play::pluck('id')->all())->toBe([$first->id, $onAnotherRecord->id])
            ->and($item->fresh())->not->toBeNull();
    });

    it('returns 404 when the play is already gone', function (): void {
        $play = Play::factory()->for(recordLasting('3:19'))->create();
        undoPlay($play->collectionItem, $play->id)->assertNoContent();

        undoPlay($play->collectionItem, $play->id)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    });

    it('returns 404 when the play is on another record', function (): void {
        $play = Play::factory()->for(recordLasting('3:19'))->create();

        undoPlay(recordLasting('2:44'), $play->id)->assertNotFound()->assertJsonPath('error.code', 'not_found');

        expect(Play::count())->toBe(1);
    });

    it('never removes a play of another collector', function (bool $throughOwnRecord): void {
        $play = Play::factory()->create();

        undoPlay($throughOwnRecord ? recordLasting('3:19') : $play->collectionItem, $play->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');

        expect(Play::count())->toBe(1);
    })->with(['through their record' => false, 'through an own record' => true]);

    it('can play the record again after an undo', function (): void {
        $item = recordLasting('3:19');
        undoPlay($item, play($item)->json('data.id'))->assertNoContent();

        play($item, (string) Str::uuid())->assertCreated();

        expect(Play::count())->toBe(1);
    });
});

it('needs a session to remove a play', function (): void {
    $play = Play::factory()->for(recordLasting('3:19'))->create();
    $this->app['auth']->forgetGuards();

    undoPlay($play->collectionItem, $play->id)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

    expect(Play::count())->toBe(1);
});

it('deletes the plays of a record that is removed from the collection', function (): void {
    $removed = Play::factory()->for(recordLasting('3:19'))->create();
    $kept = Play::factory()->for(recordLasting('2:44'))->create();

    $this->deleteJson("/api/v1/collection/items/{$removed->collection_item_id}")->assertNoContent();

    expect(Play::sole()->id)->toBe($kept->id);
});
