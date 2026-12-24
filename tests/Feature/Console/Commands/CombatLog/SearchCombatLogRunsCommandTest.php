<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\Expansion;
use App\Models\Season;
use App\Service\RaiderIO\Dtos\SearchAdvancedRun;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsResponse;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Mockery;
use Mockery\Expectation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('CombatLog')]
#[Group(Tier::FULL)]
final class SearchCombatLogRunsCommandTest extends PublicTestCase
{
    private Season $season;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->season = Season::query()->firstOrFail();

        $seasonServiceMock = Mockery::mock(SeasonServiceInterface::class);
        $seasonServiceMock->shouldReceive('getCurrentSeason')->andReturn($this->season);

        /** @var SeasonServiceInterface $seasonService */
        $seasonService = $seasonServiceMock;
        app()->instance(SeasonServiceInterface::class, $seasonService);
    }

    #[Test]
    public function handle_givenRunsReturned_exitsSuccessfullyAndPrintsRunIds(): void
    {
        // Arrange
        $run1 = $this->makeRun(1101, 999901);
        $run2 = $this->makeRun(1102, 999902);

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('searchAdvancedRuns');
        $expectation->once()->andReturn(new SearchAdvancedRunsResponse([$run1, $run2], 2));

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        // Act + Assert
        $this->artisan('combatlog:searchruns')
            ->assertSuccessful()
            ->expectsOutputToContain((string)$run1->id)
            ->expectsOutputToContain((string)$run2->id);
    }

    #[Test]
    public function handle_givenClassFilter_passesExactlyThatClassesSpecIdsInFilter(): void
    {
        // Arrange
        $rogueClass      = CharacterClass::query()->where('key', CharacterClass::CHARACTER_CLASS_ROGUE)->firstOrFail();
        $expectedSpecIds = CharacterClassSpecialization::query()
            ->where('character_class_id', $rogueClass->id)
            ->pluck('id')
            ->sort()
            ->values()
            ->all();

        $this->assertNotEmpty($expectedSpecIds, 'Seeded DB must have rogue specializations for this test to be meaningful.');

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('searchAdvancedRuns');
        $expectation->once()
            ->with(Mockery::on(function (SearchAdvancedRunsFilter $filter) use ($expectedSpecIds): bool {
                $actualSpecIds = $filter->specs->pluck('id')->sort()->values()->all();

                return $actualSpecIds === $expectedSpecIds;
            }))
            ->andReturn(new SearchAdvancedRunsResponse([], 0));

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        // Act + Assert
        $this->artisan('combatlog:searchruns', ['--class' => [CharacterClass::CHARACTER_CLASS_ROGUE]])
            ->assertSuccessful();
    }

    #[Test]
    public function handle_givenUnknownDungeonOption_returnsFailure(): void
    {
        // Arrange
        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('searchAdvancedRuns');
        $expectation->never();

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        // Act + Assert
        $this->artisan('combatlog:searchruns', ['--dungeon' => 'not-a-real-dungeon-key'])
            ->assertFailed();
    }

    #[Test]
    public function handle_givenUnknownClassOption_returnsFailureWithoutSearching(): void
    {
        // Arrange
        $searched = false;

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('searchAdvancedRuns');
        $expectation->andReturnUsing(static function () use (&$searched): SearchAdvancedRunsResponse {
            $searched = true;

            return new SearchAdvancedRunsResponse([], 0);
        });

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        // Act
        $this->artisan('combatlog:searchruns', ['--class' => ['not-a-real-class']])
            ->expectsOutputToContain('Unknown --class "not-a-real-class"')
            ->assertFailed();

        // Assert
        $this->assertFalse($searched);
    }

    #[Test]
    public function handle_givenDungeonKeyOption_passesThatDungeonInFilter(): void
    {
        // Arrange
        /** @var Dungeon $dungeon */
        $dungeon = Dungeon::query()->where('key', DungeonKey::FREEHOLD->value)->firstOrFail();

        $capturedFilter = null;

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('searchAdvancedRuns');
        $expectation->once()
            ->andReturnUsing(static function (SearchAdvancedRunsFilter $filter) use (&$capturedFilter): SearchAdvancedRunsResponse {
                $capturedFilter = $filter;

                return new SearchAdvancedRunsResponse([], 0);
            });

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        // Act
        $this->artisan('combatlog:searchruns', ['--dungeon' => $dungeon->key])
            ->assertSuccessful();

        // Assert
        $this->assertNotNull($capturedFilter);
        $this->assertSame($dungeon->id, $capturedFilter->dungeon?->id);
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Test]
    #[DataProvider('seasonOptionsProvider')]
    public function handle_givenSeasonOptions_passesTheResolvedSeasonSlugInFilter(array $options, ?string $expectedSeasonSlug): void
    {
        // Arrange
        $this->season->index = 2;
        $this->season->setRelation('expansion', Expansion::query()->where('key', Expansion::EXPANSION_MIDNIGHT)->firstOrFail());

        $capturedFilters = [];

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('searchAdvancedRuns');
        $expectation->once()
            ->andReturnUsing(static function (SearchAdvancedRunsFilter $filter) use (&$capturedFilters): SearchAdvancedRunsResponse {
                $capturedFilters[] = $filter;

                return new SearchAdvancedRunsResponse([], 0);
            });

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        // Act
        $this->artisan('combatlog:searchruns', $options)
            ->expectsOutputToContain(sprintf('season=%s ', $expectedSeasonSlug ?? 'season-mn-2'))
            ->assertSuccessful();

        // Assert
        $this->assertCount(1, $capturedFilters);
        $this->assertSame($expectedSeasonSlug, $capturedFilters[0]->seasonSlug);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: ?string}>
     */
    public static function seasonOptionsProvider(): array
    {
        return [
            'no season options'   => [[], null],
            '--ptr'               => [['--ptr' => true], 'season-mn-3-ptr'],
            '--season'            => [['--season' => 'mn-1'], 'season-mn-1'],
            '--season with --ptr' => [['--season' => 'season-tww-3', '--ptr' => true], 'season-tww-3-ptr'],
        ];
    }

    #[Test]
    public function handle_givenInvalidSeasonOption_returnsFailureWithoutSearching(): void
    {
        // Arrange
        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('searchAdvancedRuns');
        $expectation->never();

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        // Act + Assert
        $this->artisan('combatlog:searchruns', ['--season' => 'mn-2&type=characters'])
            ->expectsOutputToContain('Invalid Raider.IO season slug')
            ->assertFailed();
    }

    #[Test]
    public function handle_givenNoCurrentSeason_exitsSuccessfullyWithoutSearching(): void
    {
        // Arrange
        $seasonServiceMock = Mockery::mock(SeasonServiceInterface::class);
        $seasonServiceMock->shouldReceive('getCurrentSeason')->andReturn(null);

        /** @var SeasonServiceInterface $seasonService */
        $seasonService = $seasonServiceMock;
        app()->instance(SeasonServiceInterface::class, $seasonService);

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('searchAdvancedRuns');
        $expectation->never();

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        // Act + Assert
        $this->artisan('combatlog:searchruns')->assertSuccessful();
    }

    private function makeRun(int $id, int $challengeModeId): SearchAdvancedRun
    {
        return new SearchAdvancedRun(
            id:              $id,
            challengeModeId: $challengeModeId,
            dungeonZoneId:   0,
            memberSpecIds:   [66, 70],
            mythicLevel:     10,
            affixes:         [],
        );
    }
}
