<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;

class KeywordSearch
{
    /** @param list<string> $columns Searchable columns selected by the caller. */
    public static function filter(Builder $query, string $keywords, array $columns): void
    {
        $terms = preg_split('/\s+/u', $keywords, -1, PREG_SPLIT_NO_EMPTY);
        if (! $terms) {
            $query->whereRaw('1 = 0');

            return;
        }
        $postgres = $query->getConnection()->getDriverName() === 'pgsql';
        foreach (array_unique($terms) as $term) {
            $pattern = '%'.strtr(strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $match) use ($columns, $term, $pattern, $postgres) {
                foreach ($columns as $column) {
                    if ($postgres && $column !== 'domain') {
                        $match->orWhereRaw("CAST($column AS text) &@ ?", [$term]);
                    } else {
                        $match->orWhereRaw("lower($column) LIKE ? ESCAPE '!'", [$pattern]);
                    }
                }
            });
        }
    }
}
