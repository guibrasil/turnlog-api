<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ErrorCode;
use App\Exceptions\PictureRefusedException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The body is the picture itself, because PHP 8.3 can't read a form sent with PUT.
 */
class SaveProfilePictureRequest extends FormRequest
{
    /**
     * Only says that a picture was sent. Its bytes decide whether it is one.
     *
     * @throws PictureRefusedException
     */
    public function picture(): string
    {
        // Newer versions of PHP read a form before we can, and older ones don't. This way both refuse it.
        if (! str_starts_with(strtolower((string) $this->header('Content-Type')), 'image/')) {
            throw new PictureRefusedException(ErrorCode::ImageNotSupported);
        }

        return $this->getContent();
    }
}
