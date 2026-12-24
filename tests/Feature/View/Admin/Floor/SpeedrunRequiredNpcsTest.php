<?php

namespace Tests\Feature\View\Admin\Floor;

use App\Models\DungeonDifficulty;
use App\Models\Floor\Floor;
use App\Models\Speedrun\DungeonSpeedrunRequiredNpc;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Mapping')]
#[Group(Tier::FULL)]
final class SpeedrunRequiredNpcsTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function speedrunRequiredNpcs_givenNoNpcs_rendersEmptyStateAndAddDropdownForEveryDifficulty(): void
    {
        // Arrange
        $floor = $this->createDungeon()->floors()->firstOrFail();

        // Act
        $rendered = $this->renderPartial($floor);

        // Assert
        $this->assertStringContainsString(
            __('view_admin.floor.edit.speedrun_required_npcs.no_npcs'),
            $rendered,
        );
        $this->assertStringNotContainsString('nav-tabs', $rendered);

        foreach (DungeonDifficulty::cases() as $difficulty) {
            $this->assertStringContainsString(
                __('view_admin.floor.edit.speedrun_required_npcs.add_npc_for', [
                    'difficulty' => $difficulty->translatedName(),
                ]),
                $rendered,
            );
        }
    }

    #[Test]
    public function speedrunRequiredNpcs_givenNpcsForSomeDifficulties_rendersTabsOnlyForThoseDifficulties(): void
    {
        // Arrange
        $floor = $this->createDungeon()->floors()->firstOrFail();

        $createdNpcs = collect([DungeonDifficulty::TEN_MAN->value, DungeonDifficulty::FORTY_MAN->value])
            ->map(static fn(int $difficulty): DungeonSpeedrunRequiredNpc => DungeonSpeedrunRequiredNpc::create([
                'floor_id'   => $floor->id,
                'difficulty' => $difficulty,
                'count'      => 1,
            ]));

        try {
            // Act
            $rendered = $this->renderPartial(self::freshModel($floor));

            // Assert
            $this->assertStringContainsString('admin_speedrun_required_npcs_10_man_tab', $rendered);
            $this->assertStringContainsString('admin_speedrun_required_npcs_40_man_tab', $rendered);
            $this->assertStringNotContainsString('admin_speedrun_required_npcs_25_man_tab', $rendered);
            $this->assertStringNotContainsString('admin_speedrun_required_npcs_20_man_tab', $rendered);
            $this->assertStringNotContainsString(
                __('view_admin.floor.edit.speedrun_required_npcs.no_npcs'),
                $rendered,
            );
        } finally {
            DungeonSpeedrunRequiredNpc::whereIn('id', $createdNpcs->pluck('id'))->delete();
        }
    }

    private function renderPartial(Floor $floor): string
    {
        return view('admin.floor.speedrunrequirednpcs', [
            'dungeon' => $floor->dungeon,
            'floor'   => $floor,
        ])->render();
    }
}
