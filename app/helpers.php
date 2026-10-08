<?php

use Illuminate\Support\Facades\DB;

if (! function_exists('db_transaction')) {
    /**
     * @template TReturn
     *
     * @param  Closure(string): TReturn  $callback
     * @return TReturn
     */
    function db_transaction(Closure $callback, int $attempts = 1): mixed
    {
        $connection = config('database.transaction_connection');

        return DB::connection($connection)->transaction(
            fn (): mixed => $callback($connection),
            $attempts,
        );
    }
}

if (! function_exists('db_direct_transaction')) {
    /**
     * @template TReturn
     *
     * @param  Closure(string): TReturn  $callback
     * @return TReturn
     */
    function db_direct_transaction(Closure $callback, int $attempts = 1): mixed
    {
        $connection = config('database.direct_connection');

        return DB::connection($connection)->transaction(
            fn (): mixed => $callback($connection),
            $attempts,
        );
    }
}
