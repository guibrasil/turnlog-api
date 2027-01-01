<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Runs requests at the same moment, in every order that matters, and always in the same way.
 */
final class SimultaneousRequests
{
    /** Empties these, and the database empties the tables that belong to them. */
    private const array TABLES = [
        'users', 'releases', 'email_codes', 'personal_access_tokens', 'apple_revocations', 'cache', 'cache_locks',
    ];

    /**
     * Stops one request after its first query, runs the other until it finishes or waits
     * for a lock, and lets both finish. Then again after the second query, and so on, and
     * all of it again with the two the other way around.
     *
     * Two requests that lock the same things in opposite order always meet in one of these.
     *
     * @param  Closure(): array{ApiRequest, ApiRequest}  $prepare  Saves the data, and returns the two requests.
     * @param  Closure(RequestResult, RequestResult): void  $check  Gets the results in the order of the requests.
     * @return int How many orders were tried.
     */
    public static function inEveryOrder(Closure $prepare, Closure $check): int
    {
        $tried = 0;

        foreach ([[0, 1], [1, 0]] as [$first, $second]) {
            for ($query = 1; ; $query++) {
                self::emptyTables();
                $requests = $prepare();

                // Two identical requests are the same the other way around.
                if ($first === 1 && $requests[0]->toArray() === $requests[1]->toArray()) {
                    break;
                }

                $stopped = (new RequestProcess($requests[$first], pauseAfter: $query))->prepare();

                if ($stopped->go()->untilItStops()->isFinished()) {
                    break;
                }

                $other = (new RequestProcess($requests[$second]))->prepare()->go()->untilItStops();
                $stopped->go();
                $results = [$first => $stopped->result(), $second => $other->result()];

                $check($results[0], $results[1]);
                $tried++;
            }
        }

        return $tried;
    }

    /**
     * Lets all of them go at once. What happens then is up to chance, so this only looks for what the orders above miss.
     *
     * @param  list<ApiRequest>  $requests
     * @return list<RequestResult>
     */
    public static function together(array $requests): array
    {
        $processes = array_map(fn (ApiRequest $request): RequestProcess => new RequestProcess($request), $requests);
        array_map(fn (RequestProcess $process): RequestProcess => $process->prepare(), $processes);
        array_map(fn (RequestProcess $process): RequestProcess => $process->go(), $processes);

        return array_map(fn (RequestProcess $process): RequestResult => $process->result(), $processes);
    }

    /** How many times since it started the database has stopped a request to end a deadlock. */
    public static function deadlocks(): int
    {
        return (int) DB::selectOne("show global status like 'Innodb_deadlocks'")->Value;
    }

    public static function emptyTables(): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->delete();
        }
    }
}
