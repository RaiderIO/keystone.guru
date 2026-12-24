<?php

namespace Tests\Feature\View\Common\Maps;

use App\Models\Floor\Floor;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The map script saves this option back to the cookie on load, and reads the text '0' as "on": the page must hand it a
 * real boolean from the cookie the script writes.
 */
#[Group('View')]
#[Group('MapSettings')]
#[Group(Tier::FULL)]
final class MapHeatmapShowTooltipsOptionTest extends PublicTestCase
{
    use ProvidesDungeon;

    private const string COOKIE = 'map_heatmap_show_tooltips';

    #[\Override]
    protected function tearDown(): void
    {
        unset($_COOKIE[self::COOKIE]);

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('explore_givenTooltipsCookie_returnsBooleanOption_DataProvider')]
    public function explore_givenTooltipsCookie_returnsBooleanOption(?string $cookie, string $expectedOption): void
    {
        // Arrange
        unset($_COOKIE[self::COOKIE]);
        if ($cookie !== null) {
            $_COOKIE[self::COOKIE] = $cookie;
        }

        // Act
        $response = $this->get($this->exploreUrl());

        // Assert
        $response->assertOk();
        $response->assertSee($expectedOption, false);
    }

    /**
     * @return array<string, array{?string, string}>
     */
    public static function explore_givenTooltipsCookie_returnsBooleanOption_DataProvider(): array
    {
        return [
            'no cookie yet' => [null, '"defaultHeatmapShowTooltips":true'],
            'turned on'     => ['1', '"defaultHeatmapShowTooltips":true'],
            'turned off'    => ['0', '"defaultHeatmapShowTooltips":false'],
        ];
    }

    private function exploreUrl(): string
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, dungeonActive: true, requireDefaultFloor: true);
        /** @var Floor $floor */
        $floor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::DEFAULT_MAP_FACADE_STYLE)->first();

        return route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => $mappingVersion->gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => $floor->index,
        ]);
    }
}
