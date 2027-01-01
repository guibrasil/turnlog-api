<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SaveProfilePictureRequest;
use App\Http\Resources\ProfileResource;
use App\Models\User;
use App\Services\ProfilePictureService;
use App\Services\ProfileService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use SensitiveParameter;

class ProfilePictureController extends Controller
{
    public function __construct(
        private readonly ProfilePictureService $pictures,
        private readonly ProfileService $profiles,
    ) {}

    public function show(Request $request, #[SensitiveParameter] string $version): Response
    {
        /** @var User $user */
        $user = $request->user();
        $picture = $this->pictures->open($user, $version) ?? abort(404);

        return response($picture, headers: [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($picture),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(SaveProfilePictureRequest $request): ProfileResource
    {
        /** @var User $user */
        $user = $request->user();

        return $this->profile($this->pictures->save($user, $request->picture()));
    }

    public function destroy(Request $request): ProfileResource
    {
        /** @var User $user */
        $user = $request->user();

        return $this->profile($this->pictures->remove($user));
    }

    private function profile(User $user): ProfileResource
    {
        return new ProfileResource($this->profiles->withCounts($user));
    }
}
