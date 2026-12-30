<?php

namespace Tests\Feature\View;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PublishedState;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The address a page names for search engines and link previews. What the address is made of is up to
 * CanonicalUrlBuilderTest.
 */
#[Group('View')]
#[Group('CanonicalUrl')]
#[Group(Tier::FULL)]
final class CanonicalUrlTest extends PublicTestCase
{
    use ProvidesDungeon;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://canonical.example']);
    }

    #[Test]
    public function layout_givenRequestOnAnotherHost_namesTheAddressOnTheCanonicalHost(): void
    {
        // Act
        $response = $this->get('http://other.example/about?utm_source=x&page=2');

        // Assert
        $response->assertOk();
        self::assertSame(['https://canonical.example/about?page=2'], $this->getCanonicalLinks($response));
        self::assertSame(['https://canonical.example/about?page=2'], $this->getSharedUrls($response));
    }

    #[Test]
    public function layout_givenErrorPageOfAKnownRoute_namesNoCanonicalAddress(): void
    {
        // Act
        $response = $this->get('http://other.example/user/this-user-does-not-exist');

        // Assert
        $response->assertNotFound();
        self::assertSame([], $this->getCanonicalLinks($response));
        self::assertSame(['https://canonical.example/user/this-user-does-not-exist'], $this->getSharedUrls($response));
    }

    #[Test]
    public function viewFloor_givenAnotherDungeonInTheAddress_namesTheAddressUnderItsOwnDungeon(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true, requireDefaultFloor: true);

        $otherDungeon = Dungeon::query()->where('id', '!=', $dungeon->id)->firstOrFail();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);

        try {
            $ownAddress = (string)$this->get(route('dungeonroute.view', [$dungeon, $dungeonRoute, $dungeonRoute->getTitleSlug()]))
                ->headers->get('Location');
            $ownPath = (string)parse_url($ownAddress, PHP_URL_PATH);

            // Act
            $response = $this->get(str_replace(
                sprintf('/route/%s/', $dungeon->slug),
                sprintf('/route/%s/', $otherDungeon->slug),
                $ownPath,
            ));

            // Assert
            $response->assertOk();
            self::assertSame([sprintf('https://canonical.example%s', $ownPath)], $this->getCanonicalLinks($response));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function embed_givenUnpublishedRouteUnderAnotherDungeonAndTitle_sharesOnlyTheRequestedAddress(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true, requireDefaultFloor: true);

        $otherDungeon = Dungeon::query()->where('id', '!=', $dungeon->id)->firstOrFail();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
        $requestedPath = sprintf('/route/%s/%s/old-title/embed', $otherDungeon->slug, $dungeonRoute->public_key);

        try {
            // Act
            $response = $this->get($requestedPath);

            // Assert
            $response->assertForbidden();
            self::assertSame([], $this->getCanonicalLinks($response));
            self::assertSame([sprintf('https://canonical.example%s', $requestedPath)], $this->getSharedUrls($response));
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @param  TestResponse<Response> $response
     * @return list<string>
     */
    private function getCanonicalLinks(TestResponse $response): array
    {
        return $this->matchAddresses('/<link rel="canonical" href="([^"]*)">/', $response);
    }

    /**
     * @param  TestResponse<Response> $response
     * @return list<string>
     */
    private function getSharedUrls(TestResponse $response): array
    {
        return $this->matchAddresses('/<meta property="og:url" content="([^"]*)">/', $response);
    }

    /**
     * @param  TestResponse<Response> $response
     * @return list<string>
     */
    private function matchAddresses(string $pattern, TestResponse $response): array
    {
        preg_match_all($pattern, (string)$response->getContent(), $matches);

        return array_map(html_entity_decode(...), $matches[1]);
    }
}
