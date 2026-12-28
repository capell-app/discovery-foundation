<?php

declare(strict_types=1);

use Capell\DiscoveryFoundation\Http\Middleware\WithoutVisitorSession;
use Capell\DiscoveryFoundation\Tests\Fixtures\ClosedSiteMiddleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\get;
use function Pest\Laravel\withCookie;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    $this->sessions = storage_path('framework/testing/without-visitor-session');
    File::ensureDirectoryExists($this->sessions);
    config(['session.driver' => 'file', 'session.files' => $this->sessions]);

    Route::middleware('web')->get('/page', function (Request $request): string {
        $request->session()->put('name', 'Ada');

        return 'A page';
    });
    Route::middleware(WithoutVisitorSession::web())->get('/robots.txt', fn (Request $request): string => $request->session()->has('name') ? 'for a known visitor' : 'for nobody');
});

afterEach(function (): void {
    File::deleteDirectory($this->sessions);
});

/**
 * @param  TestResponse<Response>  $response
 * @return list<string>
 */
function cookieNamesForSessionTest(TestResponse $response): array
{
    return array_map(static fn (Cookie $cookie): string => $cookie->getName(), $response->headers->getCookies());
}

it('stores no session and sets no cookie, while other pages still do', function (): void {
    $response = get('/robots.txt')->assertOk()->assertSee('for nobody');

    expect(cookieNamesForSessionTest($response))->toBe([])
        ->and(File::files($this->sessions))->toBe([])
        ->and(config('session.driver'))->toBe('file');

    expect(cookieNamesForSessionTest(get('/page')->assertOk()))->toContain(config('session.cookie'), 'XSRF-TOKEN')
        ->and(File::files($this->sessions))->toHaveCount(1);
});

it('still knows a visitor who already has a session, and leaves that session as it was', function (): void {
    get('/page')->assertOk();
    $session = File::files($this->sessions)[0];
    $stored = $session->getContents();
    // As on a server, where the next request finds nothing of this one in memory.
    resolve(SessionManager::class)->forgetDrivers();

    $response = withCookie(config()->string('session.cookie'), $session->getFilename())->get('/robots.txt')->assertOk()->assertSee('for a known visitor');

    expect(cookieNamesForSessionTest($response))->toBe([])
        ->and($session->getContents())->toBe($stored)
        ->and(File::files($this->sessions))->toHaveCount(1);
});

it('keeps a closed site closed, with the session its form needs', function (): void {
    resolve(Router::class)->pushMiddlewareToGroup('web', ClosedSiteMiddleware::class);

    $response = get('/robots.txt')->assertUnauthorized()->assertDontSee('for nobody');

    expect(cookieNamesForSessionTest($response))->toContain(config('session.cookie'))
        ->and(File::files($this->sessions))->toHaveCount(1);
});
