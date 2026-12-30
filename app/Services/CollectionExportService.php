<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LibrarySort;
use App\Models\CollectionItem;
use App\Models\User;
use App\Support\CsvText;
use DateTimeZone;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Writes a collection to a CSV file. The file is finished before any of it is
 * sent, so a collector gets every record or an error, never half a file.
 */
class CollectionExportService
{
    private const int RECORDS_AT_A_TIME = 500;

    /** A larger file continues on disk, in a temporary file that PHP deletes. */
    private const int MAX_BYTES_IN_MEMORY = 2 * 1024 * 1024;

    /** Excel needs it to read accents. */
    private const string BYTE_ORDER_MARK = "\u{FEFF}";

    /** Some genres contain a comma or a slash, and Excel can split columns at a semicolon. */
    private const string LIST_SEPARATOR = ' | ';

    private const array HEADER = [
        'Artist',
        'Title',
        'Year',
        'Label',
        'Catalog number',
        'Country',
        'Format',
        'Genres',
        'Styles',
        'Date added',
        'Discogs ID',
    ];

    public function __construct(
        private readonly CollectionService $collections,
        private readonly LibraryQuery $library,
    ) {}

    /** Dates are those of the collector's time zone. */
    public function export(User $user, DateTimeZone $timeZone): CollectionExport
    {
        $file = fopen('php://temp/maxmemory:'.self::MAX_BYTES_IN_MEMORY, 'w+')
            ?: throw new RuntimeException('Could not open a temporary file for an export.');

        fwrite($file, self::BYTE_ORDER_MARK);
        $this->write($file, self::HEADER);

        $itemIds = $this->library->ids($this->collections->collectionOf($user)->items(), LibrarySort::Artist);

        foreach (array_chunk($itemIds, self::RECORDS_AT_A_TIME) as $ids) {
            foreach ($this->read($ids) as $item) {
                $this->write($file, $this->row($item, $timeZone));
            }
        }

        return new CollectionExport(
            filename: 'turnlog-collection-'.now($timeZone)->toDateString().'.csv',
            size: ftell($file),
            contents: $file,
        );
    }

    /**
     * Keeps the order of the ids. An item removed in the meantime is left out.
     * The full Discogs reply is large, so only the exported columns are read.
     *
     * @param  list<int>  $ids
     * @return Collection<int, CollectionItem>
     */
    private function read(array $ids): Collection
    {
        $items = CollectionItem::query()
            ->with('release:id,artist,title,year,label,catalog_number,country,format,genres,styles,discogs_id')
            ->findMany($ids, ['id', 'release_id', 'created_at'])
            ->keyBy('id');

        return collect($ids)->map(fn (int $id): ?CollectionItem => $items->get($id))->filter();
    }

    /** @return list<string|int|null> */
    private function row(CollectionItem $item, DateTimeZone $timeZone): array
    {
        $release = $item->release;

        return [
            CsvText::clean((string) $release->artist),
            CsvText::clean((string) $release->title),
            $release->year,
            CsvText::clean((string) $release->label),
            CsvText::clean((string) $release->catalog_number),
            CsvText::clean((string) $release->country),
            CsvText::clean((string) $release->format),
            $this->list($release->genres),
            $this->list($release->styles),
            $item->created_at->setTimezone($timeZone)->toDateString(),
            $release->discogs_id,
        ];
    }

    /** @param list<string>|null $values */
    private function list(?array $values): string
    {
        return implode(self::LIST_SEPARATOR, array_map(CsvText::clean(...), $values ?? []));
    }

    /**
     * @param  resource  $file
     * @param  list<string|int|null>  $cells
     */
    private function write(mixed $file, array $cells): void
    {
        if (fputcsv($file, $cells, escape: '', eol: "\r\n") === false) {
            throw new RuntimeException('Could not write a row of an export.');
        }
    }
}
