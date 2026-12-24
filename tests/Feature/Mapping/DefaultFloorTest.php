<?php

namespace Tests\Feature\Mapping;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group(Tier::FULL)]
class DefaultFloorTest extends TestCase
{
    #[Test]
    #[Group('Mapping')]
    public function defaultFloorExistence_givenDungeon_shouldHaveOneDefaultFloor(): void
    {
        // Arrange
        $zoomLevels = 5;
        /** @var Collection<int, Dungeon> $dungeons */
        $dungeons = Dungeon::with('floors')->get();

        // Act & Assert
        foreach ($dungeons as $dungeon) {
            if (in_array($dungeon->key, ['stormwindcityhorrificvision',
            ])) {
                continue;
            }

            // Act
            $defaultFloors = $dungeon->floors->filter(fn(Floor $floor) => $floor->default);

            // Assert
            Assert::assertNotEmpty($defaultFloors, sprintf('No default floor found for dungeon %s', $dungeon->key));
            Assert::assertCount(1, $defaultFloors, sprintf('Multiple default floors found for dungeon %s', $dungeon->key));
        }
    }
}
