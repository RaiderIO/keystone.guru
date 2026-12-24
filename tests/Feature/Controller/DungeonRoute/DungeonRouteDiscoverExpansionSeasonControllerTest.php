<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Expansion;
use App\Models\Season;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesExpansion;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteDiscoverExpansionSeasonControllerTest extends PublicTestCase
{
    use CreatesExpansion;
    use CreatesSeason;

    #[Test]
    #[DataProvider('seasonPageProvider')]
    public function seasonPage_givenSeasonOfRetiredExpansion_returnsNotFound(string $routeName): void
    {
        // Arrange
        $expansion = $this->createExpansion(['active' => false]);
        $season    = $this->createSeason(['expansion_id' => $expansion->id]);

        // Act
        $response = $this->get(route($routeName, ['expansion' => $expansion, 'season' => $season->index]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    #[DataProvider('seasonPageProvider')]
    public function seasonPage_givenUnknownSeasonIndex_returnsNotFound(string $routeName): void
    {
        // Arrange
        $expansion = Expansion::query()->where('active', true)->firstOrFail();
        $index     = (int)Season::query()->where('expansion_id', $expansion->id)->max('index') + 1;

        // Act
        $response = $this->get(route($routeName, ['expansion' => $expansion, 'season' => $index]));

        // Assert
        $response->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function seasonPageProvider(): array
    {
        return [
            'season'         => ['dungeonroutes.expansion.season'],
            'season popular' => ['dungeonroutes.expansion.season.popular'],
            'season new'     => ['dungeonroutes.expansion.season.new'],
        ];
    }
}
