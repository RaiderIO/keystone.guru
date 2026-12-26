<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\GameVersion\GameVersion;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Fixtures\Traits\CreatesTimedRoutes;
use Tests\TestCases\AjaxPublicTestCase;

/**
 * The timed badge in the answers the route picker and the map's route search draw their rows from.
 */
#[Group('Controller')]
#[Group('TimedMark')]
final class AjaxDungeonRouteTimedByAuthorTest extends AjaxPublicTestCase
{
    use CreatesTimedRoutes;

    #[Test]
    #[DataProvider('endpoint_DataProvider')]
    public function get_givenTimedAndOtherRoutes_saysWhichWithOneQuery(string $endpoint): void
    {
        // Arrange
        $viewer = $this->createViewer();
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 27);
        $timedRoute = $this->createRouteBy($author, ['title' => 'ZzTimed', 'level_min' => 12, 'level_max' => 28]);
        $otherRoute = $this->createRouteBy($author, ['title' => 'ZzTimed too high', 'level_min' => 28, 'level_max' => 28]);

        try {
            // Act
            [$response, $queries] = $this->countCharacterQueries(fn(): TestResponse => $this->request($endpoint, $viewer, $author));

            // Assert
            $response->assertOk();
            $timedRuns = $this->authorTimedRuns($response);
            $this->assertSame([
                'key_level'     => 27,
                'character_url' => sprintf('https://raiderio.com/characters/eu/tarren-mill/%s', self::CHARACTER_NAME),
            ], $timedRuns[$timedRoute->public_key]);
            $this->assertNull($timedRuns[$otherRoute->public_key]);
            $this->assertSame(1, $queries);
        } finally {
            $this->deleteRoutesAndUsers([$timedRoute, $otherRoute], [$author, $viewer]);
        }
    }

    #[Test]
    #[DataProvider('endpoint_DataProvider')]
    public function get_givenOnlyAHiddenCharacterTimedIt_saysNo(string $endpoint): void
    {
        // Arrange
        $viewer = $this->createViewer();
        $author = $this->createAuthor();
        $shown  = $this->createCharacter($author, isPublic: true);
        $this->createTimedRun($this->createCharacter($author), 27);
        $route = $this->createRouteBy($author, ['title' => 'ZzTimed']);

        try {
            // Act
            $onlyHidden = $this->authorTimedRuns($this->request($endpoint, $viewer, $author)->assertOk());
            $this->createTimedRun($shown, 26);
            $alsoShown = $this->authorTimedRuns($this->request($endpoint, $viewer, $author)->assertOk());

            // Assert
            $this->assertNull($onlyHidden[$route->public_key]);
            $this->assertSame(26, $alsoShown[$route->public_key]['key_level'] ?? null);
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author, $viewer]);
        }
    }

    #[Test]
    #[DataProvider('endpoint_DataProvider')]
    public function get_givenTheFeatureIsOffForTheViewer_saysNoWithoutAQuery(string $endpoint): void
    {
        // Arrange
        $viewer = $this->createViewer(battleNetCharacters: false);
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 27);
        $route = $this->createRouteBy($author, ['title' => 'ZzTimed']);

        try {
            // Act
            [$response, $queries] = $this->countCharacterQueries(fn(): TestResponse => $this->request($endpoint, $viewer, $author));

            // Assert
            $response->assertOk();
            $this->assertNull($this->authorTimedRuns($response)[$route->public_key]);
            $this->assertSame(0, $queries);
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author, $viewer]);
        }
    }

    /** @return array<string, array{string}> */
    public static function endpoint_DataProvider(): array
    {
        return [
            'route picker' => ['picker'],
            'map search'   => ['search'],
        ];
    }

    #[Test]
    public function get_givenAListThatDoesNotAskForIt_leavesItOutWithoutAQuery(): void
    {
        // Arrange
        $viewer = $this->createViewer();
        $author = $this->createAuthor();
        $this->createTimedRun($this->createCharacter($author, isPublic: true), 27);
        $route = $this->createRouteBy($author, ['title' => 'ZzTimed']);

        try {
            // Act
            [$response, $queries] = $this->countCharacterQueries(fn(): TestResponse => $this->request('table', $viewer, $author));

            // Assert
            $response->assertOk();
            $this->assertSame([$route->public_key], array_column($response->json('data'), 'public_key'));
            $this->assertArrayNotHasKey('author_timed_run', $response->json('data.0'));
            $this->assertSame(0, $queries);
        } finally {
            $this->deleteRoutesAndUsers([$route], [$author, $viewer]);
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function request(string $endpoint, User $viewer, User $author): TestResponse
    {
        $this->actingAs($viewer);

        if ($endpoint === 'search') {
            $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();

            return $this->post(sprintf('/ajax/dungeonroute/search/%s/%s', $gameVersion->getRouteKey(), $this->seasonDungeon()->getRouteKey()), [
                'user'  => $author->name,
                'title' => 'ZzTimed',
            ]);
        }

        return $this->get(sprintf('/ajax/routes?%s', http_build_query(array_filter([
            'draw'    => 1,
            'start'   => 0,
            'length'  => 10,
            'columns' => [
                ['data' => 'title', 'name' => 'title', 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => 'ZzTimed', 'regex' => 'false']],
            ],
            'order'                => [['column' => 0, 'dir' => 'asc']],
            'search'               => ['value' => '', 'regex' => 'false'],
            'user_id'              => $author->id,
            'with_timed_by_author' => $endpoint === 'picker' ? 1 : null,
        ], static fn(mixed $value): bool => $value !== null))));
    }

    /**
     * Every row has to carry the key, so a row without it fails here.
     *
     * @param  TestResponse<Response>                                           $response
     * @return array<string, array{key_level: int, character_url: string}|null>
     */
    private function authorTimedRuns(TestResponse $response): array
    {
        $timedRuns = [];
        foreach ($response->json('data') ?? $response->json() as $row) {
            $this->assertArrayHasKey('author_timed_run', $row);
            $timedRuns[$row['public_key']] = $row['author_timed_run'];
        }

        return $timedRuns;
    }
}
