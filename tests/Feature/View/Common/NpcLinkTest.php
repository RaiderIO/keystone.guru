<?php

namespace Tests\Feature\View\Common;

use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Compendium')]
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
}
