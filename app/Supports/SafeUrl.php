<?php

namespace App\Supports;

/**
 * Whether an address staff typed may become a link on the website. Refuses `javascript:` and other
 * schemes that run code, and `//host`, which looks like a path but leaves the site.
 */
final class SafeUrl
{
    private const SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public static function isAllowed(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7F\\\\]/', $url) === 1) {
            return false;
        }

        if ($url[0] === '#' || $url[0] === '/') {
            return ! str_starts_with($url, '//');
        }

        return preg_match('/^([a-z][a-z0-9+.-]*):./i', $url, $matches) === 1
            && in_array(strtolower($matches[1]), self::SCHEMES, true);
    }
}
