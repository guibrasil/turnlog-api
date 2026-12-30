<?php

declare(strict_types=1);

use App\Http\Middleware\RefuseLargeFiles;
use App\Models\CollectionItem;
use App\Models\User;
use App\Services\ProfilePictureStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\TestPicture;

const PICTURE_URL = '/api/v1/profile/picture';

/** @param array<string, string> $headers */
function sendPicture(string $image, array $headers = []): TestResponse
{
    $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'image/jpeg', ...$headers];

    return test()->call('PUT', PICTURE_URL, server: $server, content: $image);
}

function pictureDisk(): Filesystem
{
    return Storage::disk(ProfilePictureStore::DISK);
}

/** Makes the database refuse every change to an account, with an error that names the new values. */
function stopChangesToUsers(): void
{
    DB::statement("CREATE TRIGGER stop_changes BEFORE UPDATE ON users BEGIN SELECT RAISE(ABORT, 'stopped'); END");
}

/** As when the server doesn't allow it. Everything else on the disk still works. */
function stopDeletingPictures(): void
{
    $disk = Mockery::mock(pictureDisk());
    $disk->shouldReceive('deleteDirectory')->andThrow(new RuntimeException('Not allowed.'));
    Storage::set(ProfilePictureStore::DISK, $disk);
}

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

afterEach(fn () => Str::createRandomStringsNormally());

describe('PUT /profile/picture', function (): void {
    it('saves a picture that the profile then shows', function (): void {
        $address = sendPicture(TestPicture::jpeg(60, 40, 'green'))
            ->assertOk()
            ->assertJsonPath('data.id', $this->user->id)
            ->assertJsonPath('data.collection_count', 0)
            ->json('data.picture_url');

        expect($address)->toStartWith(url(PICTURE_URL).'/')
            ->and(basename($address))->toMatch('/^[0-9A-Za-z]{40}$/');
        $this->getJson('/api/v1/profile')->assertJsonPath('data.picture_url', $address);

        $picture = $this->get($address)->assertOk()->getContent();
        expect(array_slice(getimagesizefromstring($picture), 0, 3))->toBe([40, 40, IMAGETYPE_JPEG])
            ->and(TestPicture::colorAt($picture, 0.5, 0.5))->toBe('green');
    });

    it('returns the whole profile', function (): void {
        CollectionItem::factory()->for($this->user->collection()->create(['name' => 'My Collection']))->create();

        $answer = sendPicture(TestPicture::jpeg())->assertOk()->assertJsonPath('data.collection_count', 1);

        $this->getJson('/api/v1/profile')->assertExactJson($answer->json());
    });

    it('gives the address to every device that signs in', function (): void {
        $user = User::factory()->create(['email' => 'alex@example.com']);
        $address = $this->actingAs($user)->call('PUT', PICTURE_URL, server: ['CONTENT_TYPE' => 'image/jpeg'], content: TestPicture::jpeg())
            ->json('data.picture_url');
        saveCode();

        verifyCode()->assertOk()->assertJsonPath('data.user.picture_url', $address);
    });

    it('replaces the old picture, with a new address', function (): void {
        $old = sendPicture(TestPicture::jpeg(color: 'red'))->json('data.picture_url');

        $new = sendPicture(TestPicture::png(color: 'blue'))->assertOk()->json('data.picture_url');

        expect($new)->not->toBe($old)
            ->and(pictureDisk()->allFiles())->toHaveCount(1)
            ->and(TestPicture::colorAt($this->get($new)->getContent(), 0.5, 0.5))->toBe('blue');
        $this->getJson($old)->assertNotFound();
    });

    it('gives the same picture a new address when it is sent again', function (): void {
        $first = sendPicture(TestPicture::jpeg())->json('data.picture_url');

        expect(sendPicture(TestPicture::jpeg())->json('data.picture_url'))->not->toBe($first);
    });

    it('keeps no place or camera details', function (): void {
        sendPicture(TestPicture::withCameraDetails(TestPicture::jpeg()))->assertOk();

        expect(pictureDisk()->get(pictureDisk()->allFiles()[0]))->not->toContain('Exif')->not->toContain('TurnlogCam');
    });

    it('refuses what is not a JPEG or PNG, and keeps the old picture', function (string $image, string $type): void {
        $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');

        sendPicture($image, ['CONTENT_TYPE' => $type])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'image_not_supported');

        $this->get($address)->assertOk();
        expect(pictureDisk()->allFiles())->toHaveCount(1);
    })->with([
        'nothing' => ['', 'image/jpeg'],
        'text called a JPEG' => ['This is not a picture.', 'image/jpeg'],
        'HEIC' => [fn (): string => TestPicture::heic(), 'image/heic'],
        'a form' => [fn (): string => "--x\r\n\r\n".TestPicture::jpeg()."\r\n--x--", 'multipart/form-data; boundary=x'],
        'a picture sent as a form' => [fn (): string => TestPicture::jpeg(), 'application/x-www-form-urlencoded'],
    ]);

    it('goes by the content, not the declared type', function (): void {
        sendPicture(TestPicture::png(), ['CONTENT_TYPE' => 'image/heic'])->assertOk();
    });

    it('refuses a file that is too large, whether or not its size is declared', function (array $headers): void {
        sendPicture(str_pad(TestPicture::jpeg(), RefuseLargeFiles::MAX_BYTES + 1, "\0"), $headers)
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'file_too_large');

        expect(pictureDisk()->allFiles())->toBe([]);
    })->with([
        'declared' => [['CONTENT_LENGTH' => (string) (RefuseLargeFiles::MAX_BYTES + 1)]],
        'not declared' => [[]],
    ]);

    it('accepts the largest file', function (): void {
        sendPicture(str_pad(TestPicture::jpeg(), RefuseLargeFiles::MAX_BYTES, "\0"))->assertOk();
    });

    it('refuses a small file that would open into a huge picture', function (): void {
        sendPicture(TestPicture::pngClaiming(20_000, 20_000))
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'file_too_large');
    });

    it('gives the same code when PHP refuses the size first', function (): void {
        sendPicture(TestPicture::jpeg(), ['CONTENT_LENGTH' => (string) PHP_INT_MAX])
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'file_too_large');
    });

    it('does not count a refused picture as a fault', function (): void {
        $log = logWrittenDuring(fn () => sendPicture('This is not a picture.')->assertUnprocessable());

        expect($log)->toBe('');
    });

    it('keeps the old picture when the new one cannot be saved', function (Closure $break): void {
        $address = sendPicture(TestPicture::jpeg(color: 'red'))->json('data.picture_url');
        $break();

        sendPicture(TestPicture::jpeg(color: 'blue'))->assertServerError()->assertJsonPath('error.code', 'server_error');

        $this->getJson('/api/v1/profile')->assertJsonPath('data.picture_url', $address);
        expect(TestPicture::colorAt($this->get($address)->assertOk()->getContent(), 0.5, 0.5))->toBe('red')
            ->and(pictureDisk()->allFiles())->toHaveCount(1);
    })->with([
        'the database fails' => [stopChangesToUsers(...)],
        'the disk fails' => [function (): void {
            $full = Mockery::mock(pictureDisk());
            $full->shouldReceive('put')->andThrow(new RuntimeException('The disk is full.'));
            Storage::set(ProfilePictureStore::DISK, $full);
        }],
    ]);

    it('saves the new picture even when the old file cannot be deleted', function (): void {
        $version = str_repeat('a', 40);
        $this->user->forceFill(['picture_version' => $version])->save();
        // A folder with that name can't be deleted as a file.
        pictureDisk()->put("{$this->user->id}/{$version}.jpg/inside", '');

        $address = sendPicture(TestPicture::jpeg())->assertOk()->json('data.picture_url');

        $this->get($address)->assertOk();
        $this->getJson(PICTURE_URL."/{$version}")->assertNotFound();
    });

    it('deletes what an earlier failure left, only from this account', function (): void {
        pictureDisk()->put("{$this->user->id}/left.jpg", 'old');
        pictureDisk()->put('999/other.jpg', 'someone else');

        sendPicture(TestPicture::jpeg())->assertOk();

        expect(pictureDisk()->files((string) $this->user->id))->toHaveCount(1)
            ->not->toContain("{$this->user->id}/left.jpg")
            ->and(pictureDisk()->exists('999/other.jpg'))->toBeTrue();
    });

    it('saves nothing for an account that has just been deleted', function (): void {
        User::whereKey($this->user->id)->delete();

        sendPicture(TestPicture::jpeg())->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');

        expect(pictureDisk()->allFiles())->toBe([]);
    });

    it('never writes the picture or its address to the log', function (Closure $break, string $type): void {
        $version = str_repeat('v', 40);
        Str::createRandomStringsUsing(fn (): string => $version);
        $break($this->user);

        $log = logWrittenDuring(fn () => sendPicture(TestPicture::jpeg())->assertServerError());
        // What follows are the calls of this test, which hold the picture it sends.
        $log = Str::before($log, 'TestCase->call(');

        expect($log)->toContain('The profile picture could not be saved', $type, 'ProfilePictureController')
            ->not->toContain('vvvvv')
            ->not->toContain('JFIF')
            ->not->toContain(PICTURE_URL);
    })->with([
        'the database fails' => [fn (User $user) => stopChangesToUsers(), 'QueryException'],
        // A file where the account's folder should be.
        'the disk fails' => [fn (User $user) => pictureDisk()->put((string) $user->id, ''), 'UnableTo'],
    ]);
});

describe('GET /profile/picture/{version}', function (): void {
    it('is not kept by the phone', function (): void {
        $response = $this->get(sendPicture(TestPicture::jpeg())->json('data.picture_url'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
            ->and($response->headers->get('Content-Length'))->toBe((string) strlen($response->getContent()));
    });

    it('answers another collector as if it did not exist', function (): void {
        $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
        $this->actingAs(User::factory()->create());

        $answer = $this->getJson($address)->assertNotFound()->assertJsonPath('error.code', 'not_found');

        $this->getJson(PICTURE_URL.'/'.str_repeat('b', 40))->assertNotFound()->assertExactJson($answer->json());
    });

    it('never writes the address to the log when opening fails', function (): void {
        Str::createRandomStringsUsing(fn (): string => str_repeat('v', 40));
        $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
        $disk = Mockery::mock(pictureDisk());
        $disk->shouldReceive('get')->andThrow(new RuntimeException("Unable to read {$address}."));
        Storage::set(ProfilePictureStore::DISK, $disk);

        $log = logWrittenDuring(fn () => $this->getJson($address)->assertServerError());

        expect($log)->toContain('The profile picture could not be opened', 'ProfilePictureController')
            ->not->toContain('vvvvv');
    });

    it('answers not_found when the file is missing', function (): void {
        $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
        pictureDisk()->deleteDirectory((string) $this->user->id);

        $this->getJson($address)->assertNotFound();
    });
});

describe('DELETE /profile/picture', function (): void {
    it('removes the picture and returns the profile', function (): void {
        $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
        pictureDisk()->put('999/other.jpg', 'someone else');

        $answer = $this->deleteJson(PICTURE_URL)
            ->assertOk()
            ->assertJsonPath('data.picture_url', null)
            ->assertJsonPath('data.wishlist_count', 0);

        $this->getJson('/api/v1/profile')->assertExactJson($answer->json());
        $this->getJson($address)->assertNotFound();
        expect(pictureDisk()->allFiles())->toBe(['999/other.jpg']);
    });

    it('answers the same when there is no picture', function (): void {
        $this->deleteJson(PICTURE_URL)->assertOk()->assertJsonPath('data.picture_url', null);
        $this->deleteJson(PICTURE_URL)->assertOk()->assertJsonPath('data.picture_url', null);
    });

    it('keeps the picture when its file cannot be deleted', function (): void {
        $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
        stopDeletingPictures();

        $this->deleteJson(PICTURE_URL)->assertServerError()->assertJsonPath('error.code', 'server_error');

        $this->getJson('/api/v1/profile')->assertJsonPath('data.picture_url', $address);
        $this->get($address)->assertOk();
    });

    it('can be tried again when the database fails', function (): void {
        $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
        stopChangesToUsers();
        $this->deleteJson(PICTURE_URL)->assertServerError();
        $this->getJson($address)->assertNotFound();
        DB::statement('DROP TRIGGER stop_changes');

        $this->deleteJson(PICTURE_URL)->assertOk()->assertJsonPath('data.picture_url', null);
    });

    it('answers unauthenticated for an account that has just been deleted', function (): void {
        User::whereKey($this->user->id)->delete();

        $this->deleteJson(PICTURE_URL)->assertUnauthorized();
    });
});

describe('deleting the account', function (): void {
    it('deletes its picture, and no other', function (): void {
        sendPicture(TestPicture::jpeg())->assertOk();
        pictureDisk()->put("{$this->user->id}/left.jpg", 'left by a failure');
        pictureDisk()->put('999/other.jpg', 'someone else');

        $this->deleteJson('/api/v1/profile')->assertNoContent();

        expect(pictureDisk()->allFiles())->toBe(['999/other.jpg'])
            ->and(User::count())->toBe(0);
    });

    it('keeps the account when its picture cannot be deleted', function (): void {
        $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
        stopDeletingPictures();

        $this->deleteJson('/api/v1/profile')->assertServerError()->assertJsonPath('error.code', 'server_error');

        $this->getJson('/api/v1/profile')->assertJsonPath('data.picture_url', $address);
    });
});

describe('the limit', function (): void {
    it('allows 5 changes a minute, refused ones too', function (): void {
        foreach (range(1, 4) as $ignored) {
            sendPicture(TestPicture::jpeg())->assertOk();
        }
        sendPicture('This is not a picture.')->assertUnprocessable();

        $refused = sendPicture(TestPicture::jpeg())->assertTooManyRequests()->assertJsonPath('error.code', 'too_many_requests');

        expect((int) $refused->headers->get('Retry-After'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
        $this->travel(61)->seconds();
        sendPicture(TestPicture::jpeg())->assertOk();
    });

    it('allows 30 changes a day', function (): void {
        foreach (range(1, 30) as $ignored) {
            sendPicture('This is not a picture.')->assertUnprocessable();
            $this->travel(20)->seconds();
        }

        $refused = sendPicture(TestPicture::jpeg())->assertTooManyRequests();

        expect((int) $refused->headers->get('Retry-After'))->toBeGreaterThan(23 * 60 * 60);
        $this->travel(1)->day();
        sendPicture(TestPicture::jpeg())->assertOk();
    });

    it('is only for changing the picture, and only for that account', function (): void {
        foreach (range(1, 5) as $ignored) {
            $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
        }
        sendPicture(TestPicture::jpeg())->assertTooManyRequests();

        $this->get($address)->assertOk();
        $this->getJson('/api/v1/profile')->assertOk();
        $this->deleteJson(PICTURE_URL)->assertOk();
        $this->actingAs(User::factory()->create());
        sendPicture(TestPicture::jpeg())->assertOk();
    });
});

it('has no picture at first', function (): void {
    $this->getJson('/api/v1/profile')->assertJsonPath('data.picture_url', null);
});

it('requires authentication', function (): void {
    $address = sendPicture(TestPicture::jpeg())->json('data.picture_url');
    $this->app['auth']->forgetGuards();

    $this->getJson($address)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    sendPicture(TestPicture::jpeg())->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    $this->deleteJson(PICTURE_URL)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
});
