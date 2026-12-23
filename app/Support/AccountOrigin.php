<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
use LogicException;

class AccountOrigin
{
    /** @return list<string> */
    public static function hosts(): array
    {
        return app()->environment('local', 'testing') ? ['127.0.0.1', 'localhost'] : ['zanevspace.es'];
    }

    public static function urls(): UrlGenerator
    {
        $origin = rtrim((string) config('app.url'), '/');
        $parts = parse_url($origin);
        $local = app()->environment('local', 'testing');
        if (! $parts || ! in_array($parts['host'] ?? '', self::hosts(), true)
            || ($parts['scheme'] ?? '') !== ($local ? 'http' : 'https')
            || array_intersect(['path', 'user', 'pass', 'query', 'fragment'], array_keys($parts))
            || (! $local && $origin !== 'https://zanevspace.es')) {
            throw new LogicException('Invalid configured account origin.');
        }

        // Restrict only email URL generation. Normal browser redirects keep their local alias.
        $urls = clone app(UrlGenerator::class);
        $urls->setRequest(Request::create($origin));
        $urls->useOrigin($origin);
        $urls->forceScheme($parts['scheme']);

        return $urls;
    }
}
