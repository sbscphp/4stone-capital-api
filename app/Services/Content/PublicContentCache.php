<?php

namespace App\Services\Content;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Replies of the public website endpoints. Content links to other content, so any change to live
 * content outdates them all: every reply is stored with the current generation, and flush() starts
 * a new one. The key stays the same, so a new reply replaces the old one instead of piling up in
 * the database, which does not clear out expired entries by itself.
 */
class PublicContentCache
{
    private const GENERATION = 'public_content.generation';

    public function __construct(private readonly Repository $cache) {}

    /**
     * The generation is read before `$callback` runs. If content changes meanwhile, the outdated
     * reply is stored with the old generation and never served.
     *
     * @param  Closure(): (string|null)  $callback  Null is returned but not stored.
     */
    public function remember(string $key, Closure $callback): ?string
    {
        $key = 'public_content.'.hash('xxh128', $key);
        $generation = $this->generation();
        $stored = $this->cache->get($key);

        if (is_array($stored) && $stored['generation'] === $generation) {
            return $stored['body'];
        }

        $body = $callback();

        if ($body !== null) {
            $this->cache->put($key, ['generation' => $generation, 'body' => $body], now()->addMinutes((int) config('content.cache_minutes')));
        }

        return $body;
    }

    public function flush(): void
    {
        $this->cache->forever(self::GENERATION, (string) Str::ulid());
    }

    private function generation(): string
    {
        return $this->cache->rememberForever(self::GENERATION, fn (): string => (string) Str::ulid());
    }
}
