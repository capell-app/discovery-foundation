<?php

declare(strict_types=1);

namespace Capell\DiscoveryFoundation\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps nothing of a visit to an address that machines read, such as robots.txt or a sitemap: no stored session and
 * no session cookies. The "web" group still runs, so a closed site stays closed and somebody it let in is still known.
 * Only an answer that got past the group goes without a session: the form that opens a closed site needs one.
 */
final class WithoutVisitorSession
{
    private const string PASSED = 'capell.discovery.without_visitor_session';

    /**
     * The "web" group with this middleware on both sides of it, ready for a route.
     *
     * @return list<string>
     */
    public static function web(): array
    {
        return [self::class . ':outside', 'web', self::class . ':inside'];
    }

    public function handle(Request $request, Closure $next, string $place): Response
    {
        if ($place === 'inside') {
            $request->attributes->set(self::PASSED, true);
            // Laravel saves the session on the way out, with the driver named then. This one keeps it in memory.
            config(['session.driver' => 'array']);

            return $next($request);
        }

        $driver = config('session.driver');

        try {
            $response = $next($request);
        } finally {
            config(['session.driver' => $driver]);
        }

        if ($request->attributes->get(self::PASSED) === true) {
            $this->removeSessionCookies($response);
        }

        return $response;
    }

    private function removeSessionCookies(Response $response): void
    {
        $names = [config('session.cookie'), 'XSRF-TOKEN'];

        foreach ($response->headers->getCookies() as $cookie) {
            /** @var Cookie $cookie */
            if (in_array($cookie->getName(), $names, true)) {
                $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
    }
}
