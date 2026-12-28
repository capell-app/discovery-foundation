<?php

declare(strict_types=1);

use Capell\Core\Contracts\PublicRead\EvaluatesPublicPageReadCandidatesIndividually;
use Capell\Core\Contracts\PublicRead\PublicPageReadEligibility;
use Capell\Core\Data\PublicRead\PublicPageReadCandidateData;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Core\Support\PublicRead\PublicPageReadEligibilityRegistry;
use Capell\Core\Support\Publishing\PublishSentinel;
use Capell\DiscoveryFoundation\Actions\DiscoverPublicPagesAction;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->language = Language::factory()->create(['status' => true]);
    $this->site = Site::factory()->language($this->language)->withTranslations($this->language)->create();
});

// MySQL and PostgreSQL answer "unknown" about a setting that is not there; SQLite and MariaDB do not, so only a run on
// MySQL fails here when the question is asked without its missing case.
it('lists a page whose page type or own settings never mention being hidden', function (?array $typeMeta, ?array $pageMeta): void {
    $type = Blueprint::factory()->page()->create(['status' => true, 'meta' => $typeMeta]);
    $page = Page::factory()->site($this->site)->type($type)
        ->withTranslations($this->language, ['title' => 'Never hidden'], slug: '/never-hidden')
        ->create(['meta' => $pageMeta, 'visible_from' => CarbonImmutable::now()->subDay()]);

    expect(DiscoverPublicPagesAction::run($this->site, $this->language, [$page->getKey()])->pluck('pageId')->all())
        ->toBe([$page->getKey()]);
})->with([
    'no settings at all' => [null, null],
    'the home page type of a new site' => [['sitemap' => true, 'listable' => false], null],
    'a page with another setting' => [null, ['priority' => '0.8']],
    'both with another setting' => [['listable' => false], ['priority' => '0.8']],
]);

it('leaves out a page that is not for the public', function (?array $typeMeta, array $attributes): void {
    resolve(PublicPageReadEligibilityRegistry::class)->register(new class implements PublicPageReadEligibility
    {
        use EvaluatesPublicPageReadCandidatesIndividually;

        public function key(): string
        {
            return 'members-only';
        }

        public function isPubliclyReadable(PublicPageReadCandidateData $candidate): bool
        {
            return ! str_ends_with($candidate->url, '/members');
        }
    });
    $type = Blueprint::factory()->page()->create(['status' => true, 'meta' => $typeMeta]);
    $page = Page::factory()->site($this->site)->type($type)
        ->withTranslations($this->language, ['title' => 'Not public'], slug: $attributes['slug'] ?? '/not-public')
        ->create([
            'meta' => $attributes['meta'] ?? ['priority' => '0.8'],
            'visible_from' => $attributes['visible_from'] ?? CarbonImmutable::now()->subDay(),
            'visible_until' => $attributes['visible_until'] ?? null,
        ]);

    expect(DiscoverPublicPagesAction::run($this->site, $this->language, [$page->getKey()]))->toBeEmpty();
})->with([
    'hidden' => [null, ['meta' => ['hidden' => true]]],
    'hidden page type' => [['hidden' => true], []],
    'noindex' => [null, ['meta' => ['robots' => ['noindex']]]],
    'draft' => [null, ['visible_from' => PublishSentinel::draftValue()]],
    'expired' => [null, ['visible_until' => CarbonImmutable::now()->subHour()]],
    'restricted address' => [null, ['slug' => '/members']],
    'restricted page type' => [['accessible' => false], []],
]);
