<?php

namespace Tests\Feature\Controller;

use App\Models\CharacterClass;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Fixtures\Traits\CreatesTimedRoutes;
use Tests\TestCases\PublicTestCase;

/**
 * The highest timed key and the Raider.IO score on the creator directory's card and on the creator profile.
 */
#[Group('Controller')]
#[Group('CreatorTimedKey')]
final class CreatorTimedKeyTest extends PublicTestCase
{
    use CreatesTimedRoutes;

    #[Test]
    #[DataProvider('page_DataProvider')]
    public function page_givenAPublicCharacter_showsItsHighestTimedKeyOfTheSeason(string $page): void
    {
        // Arrange
        $viewer    = $this->createViewer();
        $creator   = $this->createAuthor();
        $character = $this->createCharacter($creator, isPublic: true);
        $character->update([
            'name'               => 'Zzqthrällgar',
            'realm_slug'         => 'tarren-mill',
            'character_class_id' => CharacterClass::query()->where('key', CharacterClass::CHARACTER_CLASS_MAGE)->firstOrFail()->id,
        ]);
        $this->createTimedRun($character, 14);
        $this->createTimedRun($character, 17, ['dungeon_id' => $this->seasonDungeon(1)->id]);
        $this->createTimedRun($character, 26, ['season_id' => $this->otherSeason()->id]);
        $this->setScore($character, 3012.4, '#ff8000');
        $hiddenCharacter = $this->createCharacter($creator);
        $this->createTimedRun($hiddenCharacter, 25);
        $this->setScore($hiddenCharacter, 3999);
        $routes = $this->createListedRoutes($creator);

        try {
            // Act
            $response = $this->visit($page, $viewer, $creator);

            // Assert
            $response->assertOk();
            $response->assertSee(__('view_creator.timedkey.highest_timed', ['level' => 17]));
            $response->assertSee('Zzqthrällgar');
            $response->assertSee('href="https://raiderio.com/characters/eu/tarren-mill/Zzqthr%C3%A4llgar" target="_blank" rel="noopener"', false);
            $response->assertSee(sprintf('background-color: %s', $character->refresh()->characterClass->color), false);
            $this->assertMatchesRegularExpression('/<a class="raiderio_score [^>]*style="color: #ff8000"[^>]*>3012<\/a>/', (string)$response->getContent());
            // As in the badge: the author's name ends in a random number that can hold these digits
            $response->assertDontSee('>3999<', false);
            $response->assertDontSee('+25');
            $response->assertDontSee('+26');
            $response->assertDontSee(self::CHARACTER_NAME);
        } finally {
            $this->deleteRoutesAndUsers($routes, [$creator, $viewer]);
        }
    }

    #[Test]
    #[DataProvider('page_givenNothingToShow_DataProvider')]
    public function page_givenNothingToShow_showsNoKeyAndNoCharacter(string $page, string $case): void
    {
        // Arrange
        $viewer    = $this->createViewer(battleNetCharacters: $case !== 'feature off');
        $creator   = $this->createAuthor();
        $character = $this->createCharacter($creator, isPublic: $case !== 'private character');
        match ($case) {
            'no timed run'   => null,
            'another season' => $this->createTimedRun($character, 17, ['season_id' => $this->otherSeason()->id]),
            default          => $this->createTimedRun($character, 17),
        };
        if (!in_array($case, ['no timed run', 'another season'], true)) {
            $this->setScore($character, 3012);
        }
        if ($case === 'unlinked') {
            $character->delete();
        }
        $routes = $this->createListedRoutes($creator);

        try {
            // Act
            $response = $this->visit($page, $viewer, $creator);

            // Assert
            $response->assertOk();
            $response->assertSee($creator->name);
            $response->assertDontSee('creator_timed_key');
            $response->assertDontSee('raiderio_score');
            $response->assertDontSee(self::CHARACTER_NAME);
        } finally {
            $this->deleteRoutesAndUsers($routes, [$creator, $viewer]);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function page_givenNothingToShow_DataProvider(): array
    {
        $cases = [];
        foreach (['directory', 'profile'] as $page) {
            foreach (['private character', 'no timed run', 'another season', 'feature off', 'unlinked'] as $case) {
                $cases[sprintf('%s, %s', $page, $case)] = [$page, $case];
            }
        }

        return $cases;
    }

    /** @return array<string, array{string}> */
    public static function page_DataProvider(): array
    {
        return [
            'directory' => ['directory'],
            'profile'   => ['profile'],
        ];
    }

    #[Test]
    public function directory_givenMoreCreators_usesNoMoreQueries(): void
    {
        // Arrange
        $viewer   = $this->createViewer();
        $creators = [$this->createAuthor(), $this->createAuthor()];
        $routes   = [];
        foreach ($creators as $creator) {
            $this->createTimedRun($character = $this->createCharacter($creator, isPublic: true), 17);
            $this->setScore($character, 2500);
            $routes = [...$routes, ...$this->createListedRoutes($creator)];
        }

        try {
            // Act
            [$response, $queries] = $this->countCharacterQueries(fn(): TestResponse => $this->actingAs($viewer)->get(route('creators.index', ['search' => 'ZzTestAuthor'])));

            // Assert
            $this->assertSame(2, substr_count((string)$response->getContent(), 'class="creator_timed_key '));
            $this->assertSame(2, substr_count((string)$response->getContent(), 'class="raiderio_score '));
            // The timed keys, the shown characters and their scores
            $this->assertSame(3, $queries);
        } finally {
            $this->deleteRoutesAndUsers($routes, [...$creators, $viewer]);
        }
    }

    /**
     * @return TestResponse<Response>
     */
    private function visit(string $page, User $viewer, User $creator): TestResponse
    {
        return $this->actingAs($viewer)->get($page === 'directory'
            ? route('creators.index', ['search' => $creator->name])
            : route('profile.view', ['user' => $creator]));
    }

    private function otherSeason(): Season
    {
        return Season::query()->where('id', '!=', $this->currentSeason()->id)->orderByDesc('id')->firstOrFail();
    }

    /**
     * @return array<int, DungeonRoute>
     */
    private function createListedRoutes(User $creator): array
    {
        return array_map(
            fn(): DungeonRoute => $this->createRouteBy($creator, ['level_min' => null, 'level_max' => null]),
            range(1, (int)config('keystoneguru.creators.min_published_routes')),
        );
    }
}
