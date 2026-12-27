<?php

declare(strict_types=1);

namespace App\Exceptions\Discogs;

/** Discogs answered, but with something we can't read or can't use. */
class DiscogsIncompleteReplyException extends DiscogsException {}
