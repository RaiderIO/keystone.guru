<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Dungeon;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Dungeon')]
#[Group(Tier::FULL)]
final class DungeonControllerChangeContextTest extends PublicTestCase
{
    #[Test]
    public function changeContext_givenUser_storesTheDungeonAndRedirectsBack(): void
    {
        // Arrange
        $current = Dungeon::query()->where('active', true)->orderBy('id')->firstOrFail();
        $target  = Dungeon::query()->where('active', true)->where('id', '>', $current->id)->orderBy('id')->firstOrFail();
        $user    = User::factory()->create(['dungeon_id' => $current->id]);

        try {
            // Act
            $response = $this->actingAs($user)
                ->from(route('misc.affixes'))
                ->get(route('dungeon.changecontext', ['dungeon' => $target]));

            // Assert
            $response->assertRedirect(route('misc.affixes'));
            $this->assertSame($target->id, $user->refresh()->dungeon_id);
        } finally {
            $user->delete();
        }
    }
}
