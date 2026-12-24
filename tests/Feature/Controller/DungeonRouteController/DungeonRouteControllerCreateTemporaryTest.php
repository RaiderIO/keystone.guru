<?php

namespace Tests\Feature\Controller\DungeonRouteController;

use App\Models\Dungeon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonRouteController')]
#[Group(Tier::FULL)]
final class DungeonRouteControllerCreateTemporaryTest extends PublicTestCase
{
    #[Test]
    public function createTemporary_givenGuest_returnsNewTemporaryRouteFormWithEveryDungeon(): void
    {
        // Act
        $response = $this->get(route('dungeonroute.temporary.new'));

        // Assert
        $response->assertOk();
        $response->assertViewIs('dungeonroute.newtemporary');
        $response->assertSee(__('view_dungeonroute.newtemporary.header'));
        $response->assertViewHas('dungeons', static fn(Collection $dungeons): bool => $dungeons->isNotEmpty()
            && $dungeons->pluck('id')->sort()->values()->all() === Dungeon::query()->orderBy('id')->pluck('id')->all());
    }
}
