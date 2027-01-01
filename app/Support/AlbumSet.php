<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Release;

/**
 * Albums, whichever their pressing. Two releases are the same album when Discogs gives
 * them the same master or, when one has none, when their artist and title are the same.
 */
final class AlbumSet
{
    /** @var array<int, true> */
    private array $masters = [];

    /** @var array<string, true> */
    private array $names = [];

    /** @var array<string, true> */
    private array $namesWithoutMaster = [];

    /** @param iterable<Release> $releases */
    public function __construct(iterable $releases = [])
    {
        foreach ($releases as $release) {
            $this->add($release);
        }
    }

    public function add(Release $release): void
    {
        $name = $this->name($release);
        $this->names[$name] = true;

        if ($release->master_id === null) {
            $this->namesWithoutMaster[$name] = true;
        } else {
            $this->masters[$release->master_id] = true;
        }
    }

    public function has(Release $release): bool
    {
        return $release->master_id === null
            ? isset($this->names[$this->name($release)])
            : isset($this->masters[$release->master_id]) || isset($this->namesWithoutMaster[$this->name($release)]);
    }

    private function name(Release $release): string
    {
        return mb_strtolower("{$release->artist}\n{$release->title}");
    }
}
