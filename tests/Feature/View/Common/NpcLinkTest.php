<?php

namespace Tests\Feature\View\Common;

use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Compendium')]
#[Group(Tier::FULL)]
final class NpcLinkTest extends PublicTestCase
{
    #[Test]
    public function render_givenNoCompendiumRequest_linksToTheRetailCompendium(): void
    {
        // Arrange
        $npc = Npc::query()->with(['classification', 'type', 'characteristics', 'npcHealths'])->firstOrFail();

        // Act
        $result = view('common.npc.link', [
            'npc'                    => $npc,
            'currentUserGameVersion' => GameVersion::getDefaultGameVersion(),
        ])->render();

        // Assert
        $this->assertStringContainsString(url(sprintf('/compendium/retail/npc/%d', $npc->id)), $result);
    }

    #[Test]
    public function render_givenBoss_returnsTranslatedAltText(): void
    {
        // Arrange
        $npc = Npc::query()
            ->with(['classification', 'type', 'characteristics', 'npcHealths'])
            ->where('classification_id', NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS])
            ->firstOrFail();

        // Act
        $result = view('common.npc.link', [
            'npc'                    => $npc,
            'currentUserGameVersion' => GameVersion::getDefaultGameVersion(),
        ])->render();

        // Assert
        $this->assertStringContainsString('alt="Boss"', $result);
        $this->assertStringNotContainsString('__(', $result);
    }
}
