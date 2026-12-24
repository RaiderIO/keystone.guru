<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonFloorSwitchMarker;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorCouplingDirection;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Mapping\MappingVersion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ActsAsNonAdmin;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonFloorSwitchMarker')]
#[Group(Tier::FULL)]
final class AjaxDungeonFloorSwitchMarkerControllerTest extends AjaxPublicTestCase
{
    use CreatesDungeon;
    use ActsAsNonAdmin;

    #[Test]
    public function store_givenHiddenInFacade_createsTheMarker(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersionAndFloor();

        try {
            // Act
            $response = $this->postJson($this->storeUrl($mappingVersion), $this->payload($mappingVersion, $floor, 1));

            // Assert
            $response->assertSuccessful();
            $this->assertTrue((bool)DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->firstOrFail()->hidden_in_facade);
        } finally {
            DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        }
    }

    #[Test]
    public function store_givenThePlaceholderIdOfANewMapObject_createsItWithAGeneratedId(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersionAndFloor();

        try {
            // Act
            $response = $this->postJson($this->storeUrl($mappingVersion), [
                ...$this->payload($mappingVersion, $floor, 0),
                'id' => -1,
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertGreaterThan(0, $response->json('id'));
            $this->assertTrue(DungeonFloorSwitchMarker::query()->whereKey($response->json('id'))->exists());
        } finally {
            DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        }
    }

    #[Test]
    public function store_givenAnEmptyHiddenInFacade_returnsValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersionAndFloor();

        try {
            // Act
            $response = $this->postJson($this->storeUrl($mappingVersion), $this->payload($mappingVersion, $floor, ''));

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['hidden_in_facade']);
            $this->assertSame(0, DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->count());
        } finally {
            DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        }
    }

    #[Test]
    public function store_givenNonAdminUser_returnsForbiddenAndCreatesNothing(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersionAndFloor();
        $lastMappingChangeLogId   = (int)MappingChangeLog::query()->max('id');
        $this->actingAs($this->findNonAdminUser());

        try {
            // Act
            $response = $this->postJson($this->storeUrl($mappingVersion), $this->payload($mappingVersion, $floor, 1));

            // Assert
            $this->assertRefusedByRoleMiddleware($response);
            $this->assertFalse(DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->exists());
        } finally {
            DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->delete();
            MappingChangeLog::query()->where('id', '>', $lastMappingChangeLogId)->delete();
        }
    }

    #[Test]
    public function store_givenADirection_storesItAsTheEnumCaseAndReturnsTheString(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersionAndFloor();

        try {
            // Act
            $response = $this->postJson($this->storeUrl($mappingVersion), [
                ...$this->payload($mappingVersion, $floor, 0),
                'direction' => FloorCouplingDirection::Left->value,
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertSame('left', $response->json('direction'));
            $this->assertSame(
                FloorCouplingDirection::Left,
                DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->firstOrFail()->direction,
            );
        } finally {
            DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        }
    }

    #[Test]
    public function store_givenTheNoDirectionPlaceholder_storesNoDirection(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersionAndFloor();

        try {
            // Act
            $response = $this->postJson($this->storeUrl($mappingVersion), [
                ...$this->payload($mappingVersion, $floor, 0),
                'direction' => '-1',
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertNull(DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->firstOrFail()->direction);
        } finally {
            DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        }
    }

    #[Test]
    public function store_givenAnUnknownDirection_returnsValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersionAndFloor();

        try {
            // Act
            $response = $this->postJson($this->storeUrl($mappingVersion), [
                ...$this->payload($mappingVersion, $floor, 0),
                'direction' => 'diagonal',
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['direction']);
            $this->assertSame(0, DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->count());
        } finally {
            DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        }
    }

    /**
     * @return array{MappingVersion, Floor}
     */
    private function createMappingVersionAndFloor(): array
    {
        $dungeon = $this->createDungeon();

        /** @var MappingVersion $mappingVersion */
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();
        /** @var Floor $floor */
        $floor = $dungeon->floors()->firstOrFail();

        return [$mappingVersion, $floor];
    }

    private function storeUrl(MappingVersion $mappingVersion): string
    {
        return sprintf('/ajax/admin/mappingVersion/%d/dungeonfloorswitchmarker', $mappingVersion->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MappingVersion $mappingVersion, Floor $floor, int|string $hiddenInFacade): array
    {
        return [
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $floor->id,
            'target_floor_id'    => $floor->id,
            'hidden_in_facade'   => $hiddenInFacade,
            'lat'                => -100,
            'lng'                => 100,
        ];
    }
}
