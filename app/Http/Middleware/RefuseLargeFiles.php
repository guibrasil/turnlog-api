<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ErrorCode;
use App\Exceptions\PictureRefusedException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops a file that is too large before Laravel reads all of it into memory.
 */
class RefuseLargeFiles
{
    public const int MAX_BYTES = 5 * 1024 * 1024;

    /** @throws PictureRefusedException */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isTooLarge($request)) {
            throw new PictureRefusedException(ErrorCode::FileTooLarge);
        }

        return $next($request);
    }

    private function isTooLarge(Request $request): bool
    {
        $declared = $request->headers->get('Content-Length');

        if (is_numeric($declared)) {
            return (int) $declared > self::MAX_BYTES;
        }

        // The size isn't always declared, so count, but never past the limit.
        return strlen(stream_get_contents($request->getContent(asResource: true), self::MAX_BYTES + 1)) > self::MAX_BYTES;
    }
}
