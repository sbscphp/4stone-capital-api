<?php

namespace App\Services;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Shared plumbing for model services: paging limits, whitelisted sorting and transactions.
 * Business logic never lives here — only behaviour every service would otherwise repeat.
 */
abstract class BaseService
{
    protected const DEFAULT_PER_PAGE = 20;

    protected const MAX_PER_PAGE = 100;

    /**
     * Run a multi-write operation atomically. Deadlocks are retried, so the callback must be
     * safe to run more than once (no external calls inside — make those before or after).
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    protected function transaction(Closure $callback, int $attempts = 3): mixed
    {
        return DB::transaction($callback, $attempts);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function perPage(array $filters): int
    {
        return min(max((int) ($filters['per_page'] ?? static::DEFAULT_PER_PAGE), 1), static::MAX_PER_PAGE);
    }

    /**
     * Order by `?sort=field` / `?sort=-field` when the field is whitelisted, else by the default.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $sortable
     * @return Builder<TModel>
     */
    protected function applySort(Builder $query, array $filters, array $sortable, string $default = '-created_at'): Builder
    {
        $requested = (string) ($filters['sort'] ?? '');
        $sort = in_array(ltrim($requested, '-'), $sortable, true) ? $requested : $default;

        return $query->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, TModel>
     */
    protected function paginateQuery(Builder $query, array $filters): LengthAwarePaginator
    {
        return $query->paginate($this->perPage($filters))->withQueryString();
    }
}
