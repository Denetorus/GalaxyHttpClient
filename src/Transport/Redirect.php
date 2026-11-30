<?php
declare(strict_types=1);

namespace Galaxy\HttpClient\Transport;

use Galaxy\HttpClient\Exception\TransportException;

/** Minimal same-origin redirect policy; credentials and request bodies never cross origins. */
final class Redirect
{

    public static function resolveSameOriginUrl(string $base, string $location): string
    {

        $old = parse_url($base);
        $next = parse_url($location);
        if ($next === false || $location === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $location)
            || isset($next['user']) || isset($next['pass']) || (isset($next['scheme']) && !isset($next['host']))) {
            throw new TransportException(ErrorKind::Other, 0);
        }

        $scheme = strtolower($next['scheme'] ?? $old['scheme']);
        $host = strtolower($next['host'] ?? $old['host']);
        $port = $next['port'] ?? (isset($next['host']) ? ($scheme === 'https' ? 443 : 80)
            : ($old['port'] ?? ($scheme === 'https' ? 443 : 80)));
        $oldPort = $old['port'] ?? (strtolower($old['scheme']) === 'https' ? 443 : 80);
        if ($scheme !== strtolower($old['scheme']) || $host !== strtolower($old['host']) || $port !== $oldPort) {
            throw new TransportException(ErrorKind::Other, 0);
        }

        $path = $next['path'] ?? '';
        if ($path === '') {
            $path = $old['path'] ?? '/';
        } elseif ($path[0] !== '/') {
            $path = substr($old['path'] ?? '/', 0, strrpos($old['path'] ?? '/', '/') + 1) . $path;
        }

        $trailingDot = str_ends_with($path, '/..') || str_ends_with($path, '/.');
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '.') {
                $segments[] = $segment;
            }
        }
        $path = implode('/', $segments);
        if ($trailingDot) {
            $path .= '/';
        }

        $query = $next['query'] ?? ((!isset($next['path']) || $next['path'] === '') ? ($old['query'] ?? null) : null);
        return $scheme . '://' . $old['host'] . (isset($old['port']) ? ':' . $old['port'] : '')
        . $path . ($query === null ? '' : '?' . $query);

    }

}
