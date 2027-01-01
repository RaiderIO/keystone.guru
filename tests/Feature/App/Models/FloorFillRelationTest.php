<?php

namespace Tests\Feature\App\Models;

use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\KillZone\KillZone;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Floor')]
#[Group(Tier::FULL)]
final class FloorFillRelationTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function fillRelation_givenTheFloorsOfTheModels_returnsModelsWithThoseFloorsAndNoQuery(): void
    {
        // Arrange
        [$dungeon] = $this->findDungeon(minActiveFloors: 2);
        $floors    = $dungeon->floors;
        /** @var Floor $firstFloor */
        $firstFloor = $floors->firstOrFail();
        /** @var Floor $lastFloor */
        $lastFloor = $floors->last();
        $onFirst   = new KillZone()->forceFill(['floor_id' => $firstFloor->id]);
        $onLast    = new KillZone()->forceFill(['floor_id' => $lastFloor->id]);
        $nowhere   = new KillZone()->forceFill(['floor_id' => null]);
        $queries   = $this->recordQueries();

        // Act
        Floor::fillRelation(new EloquentCollection([$onFirst, $onLast, $nowhere]), $floors);

        // Assert
        $this->assertNotSame($firstFloor->id, $lastFloor->id);
        $this->assertSame($firstFloor, $onFirst->floor);
        $this->assertSame($lastFloor, $onLast->floor);
        $this->assertTrue($nowhere->relationLoaded('floor'));
        $this->assertNull($nowhere->getRelation('floor'));
        $this->assertSame([], $queries->all());
    }

    #[Test]
    public function fillRelation_givenAModelOnAFloorThatIsNotGiven_returnsThatFloorFromTheDatabase(): void
    {
        // Arrange
        [$dungeon] = $this->findDungeon(minActiveFloors: 2);
        $floors    = $dungeon->floors;
        /** @var Floor $givenFloor */
        $givenFloor = $floors->firstOrFail();
        /** @var Floor $missingFloor */
        $missingFloor = $floors->last();
        $onGiven      = new KillZone()->forceFill(['floor_id' => $givenFloor->id]);
        $onMissing    = new KillZone()->forceFill(['floor_id' => $missingFloor->id]);
        $queries      = $this->recordQueries();

        // Act
        Floor::fillRelation(new EloquentCollection([$onGiven, $onMissing]), new EloquentCollection([$givenFloor]));

        // Assert
        $this->assertSame($givenFloor, $onGiven->floor);
        $this->assertTrue($onMissing->relationLoaded('floor'));
        $this->assertSame($missingFloor->id, $onMissing->floor->id);
        $this->assertCount(1, $queries);
    }

    #[Test]
    public function fillRelation_givenNoFloors_returnsTheFloorsFromTheDatabase(): void
    {
        // Arrange
        [$dungeon] = $this->findDungeon(minActiveFloors: 1);
        /** @var Floor $floor */
        $floor    = $dungeon->floors->firstOrFail();
        $killZone = new KillZone()->forceFill(['floor_id' => $floor->id]);
        $queries  = $this->recordQueries();

        // Act
        Floor::fillRelation(new EloquentCollection([$killZone]), null);

        // Assert
        $this->assertTrue($killZone->relationLoaded('floor'));
        $this->assertSame($floor->id, $killZone->floor->id);
        $this->assertCount(1, $queries);
    }

    #[Test]
    public function fillRelation_givenAnotherRelationName_returnsModelsWithThatRelationFilledByItsOwnKey(): void
    {
        // Arrange
        [$dungeon] = $this->findDungeon(minActiveFloors: 2);
        $floors    = $dungeon->floors;
        /** @var Floor $floor */
        $floor = $floors->firstOrFail();
        /** @var Floor $targetFloor */
        $targetFloor = $floors->last();
        $floorUnion  = new FloorUnion()->forceFill(['floor_id' => $floor->id, 'target_floor_id' => $targetFloor->id]);

        // Act
        Floor::fillRelation(new EloquentCollection([$floorUnion]), $floors, 'targetFloor');

        // Assert
        $this->assertNotSame($floor->id, $targetFloor->id);
        $this->assertSame($targetFloor, $floorUnion->targetFloor);
        $this->assertFalse($floorUnion->relationLoaded('floor'));
    }

    /**
     * @return Collection<int, string> The SQL of every query from now on
     */
    private function recordQueries(): Collection
    {
        /** @var Collection<int, string> $queries */
        $queries = new Collection();
        DB::listen(static function (QueryExecuted $query) use ($queries): void {
            $queries->push($query->sql);
        });

        return $queries;
    }
}
