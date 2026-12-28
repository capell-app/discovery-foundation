<?php

declare(strict_types=1);

namespace Capell\DiscoveryFoundation\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A site that is closed: every address answers with the form that opens it. */
final class ClosedSiteMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        return response('The form', 401);
    }
}
