<?php

declare(strict_types=1);

namespace App\Support;

/**
 * A barcode as scanned or typed, which may have spaces or hyphens.
 */
final readonly class Barcode
{
    private string $digits;

    public function __construct(string $barcode)
    {
        $this->digits = (string) preg_replace('/\D/', '', $barcode);
    }

    /**
     * A 12-digit UPC is the same number as a 13-digit EAN that starts with 0,
     * and Discogs may have either one.
     *
     * @return list<string>
     */
    public function forms(): array
    {
        return match (true) {
            strlen($this->digits) === 12 => [$this->digits, "0{$this->digits}"],
            strlen($this->digits) === 13 && $this->digits[0] === '0' => [substr($this->digits, 1), $this->digits],
            default => [$this->digits],
        };
    }
}
