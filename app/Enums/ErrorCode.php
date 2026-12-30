<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The error codes the apps rely on. A published value never changes.
 */
enum ErrorCode: string
{
    case BadRequest = 'bad_request';
    case Unauthenticated = 'unauthenticated';
    case Forbidden = 'forbidden';
    case NotFound = 'not_found';
    case ValidationFailed = 'validation_failed';
    case TooManyRequests = 'too_many_requests';
    case DiscogsUnavailable = 'discogs_unavailable';
    case ServerError = 'server_error';
    case CodeInvalid = 'code_invalid';
    case CodeExpired = 'code_expired';
    case CodeAttemptsExceeded = 'code_attempts_exceeded';
    case IdentityTokenInvalid = 'identity_token_invalid';
    case EmailNotVerified = 'email_not_verified';
    case SignInUnavailable = 'sign_in_unavailable';
    case ImageNotSupported = 'image_not_supported';
    case FileTooLarge = 'file_too_large';

    public static function fromStatus(int $status): self
    {
        return match (true) {
            $status === 401 => self::Unauthenticated,
            $status === 403 => self::Forbidden,
            $status === 404 => self::NotFound,
            $status === 422 => self::ValidationFailed,
            $status === 429 => self::TooManyRequests,
            $status >= 400 && $status < 500 => self::BadRequest,
            default => self::ServerError,
        };
    }

    public function status(): int
    {
        return match ($this) {
            self::BadRequest => 400,
            self::Unauthenticated => 401,
            self::Forbidden => 403,
            self::NotFound => 404,
            self::ValidationFailed,
            self::CodeInvalid,
            self::CodeExpired,
            self::CodeAttemptsExceeded,
            self::IdentityTokenInvalid,
            self::EmailNotVerified,
            self::ImageNotSupported => 422,
            self::FileTooLarge => 413,
            self::TooManyRequests => 429,
            self::DiscogsUnavailable,
            self::SignInUnavailable => 502,
            self::ServerError => 500,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::BadRequest => 'This request could not be processed.',
            self::Unauthenticated => 'You need to sign in.',
            self::Forbidden => 'You are not allowed to do this.',
            self::NotFound => 'We could not find what you were looking for.',
            self::ValidationFailed => 'Some of the information is not valid.',
            self::TooManyRequests => 'Too many requests. Please try again soon.',
            self::DiscogsUnavailable => 'Discogs is not available right now. Please try again later.',
            self::ServerError => 'Something went wrong. Please try again later.',
            self::CodeInvalid => 'This code is not correct.',
            self::CodeExpired => 'This code has expired. Please ask for a new one.',
            self::CodeAttemptsExceeded => 'Too many wrong tries. Please ask for a new code.',
            self::IdentityTokenInvalid => 'This sign-in could not be confirmed. Please try again.',
            self::EmailNotVerified => 'The email address of this account is not verified.',
            self::SignInUnavailable => 'This way to sign in is not available right now. Please try again later.',
            self::ImageNotSupported => 'This picture could not be read. Please use a JPEG or PNG.',
            self::FileTooLarge => 'This file is too large.',
        };
    }
}
