<?php

namespace Tests\Feature\Console\Commands\Scheduler;

use App\Console\Commands\Scheduler\RefreshAffixGroupEaseTiers;
use App\Models\GameServerRegion;
use App\Service\AffixGroup\AffixGroupEaseTierServiceInterface;
use App\Service\AffixGroup\ArchonApiServiceInterface;
use App\Service\Telemetry\TelemetryServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Both services are stubbed: the Archon API is external, and parsing a tier list writes a new tier pull every other
 * test would then read.
 */
#[Group('Console')]
#[Group('AffixGroupEaseTier')]
#[Group(Tier::FULL)]
final class RefreshAffixGroupEaseTiersTest extends PublicTestCase
{
    /** @var list<array{tierLists: array<string, mixed>, regionId: int}> */
    private array $parsedTierLists = [];

    #[Test]
    public function handle_givenTierListResponse_returnsItParsedForTheDefaultRegion(): void
    {
        // Arrange
        $tierLists = ['encounterTierList' => ['label' => 'Overall', 'tiers' => []]];
        $this->bindServices($tierLists);

        // Act
        $this->artisan(RefreshAffixGroupEaseTiers::class)->assertSuccessful();

        // Assert
        $this->assertSame([
            [
                'tierLists' => $tierLists,
                'regionId'  => GameServerRegion::getDefaultRegion()->id,
            ],
        ], $this->parsedTierLists);
    }

    #[Test]
    public function handle_givenResponseWithoutEncounterTierList_returnsNothingParsed(): void
    {
        // Arrange
        $this->bindServices(['error' => 'Rate limited']);

        // Act
        $this->artisan(RefreshAffixGroupEaseTiers::class)->assertSuccessful();

        // Assert
        $this->assertSame([], $this->parsedTierLists);
    }

    /**
     * @param array<string, mixed> $tierLists
     */
    private function bindServices(array $tierLists): void
    {
        $archonApiService = $this->createStubPublic(ArchonApiServiceInterface::class);
        $archonApiService->method('getDungeonEaseTierListOverall')->willReturn($tierLists);
        app()->instance(ArchonApiServiceInterface::class, $archonApiService);

        $affixGroupEaseTierService = $this->createStubPublic(AffixGroupEaseTierServiceInterface::class);
        $affixGroupEaseTierService->method('parseTierList')->willReturnCallback(
            function (array $tierListsResponse, GameServerRegion $region): null {
                $this->parsedTierLists[] = ['tierLists' => $tierListsResponse, 'regionId' => $region->id];

                return null;
            },
        );
        app()->instance(AffixGroupEaseTierServiceInterface::class, $affixGroupEaseTierService);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));
    }
}
