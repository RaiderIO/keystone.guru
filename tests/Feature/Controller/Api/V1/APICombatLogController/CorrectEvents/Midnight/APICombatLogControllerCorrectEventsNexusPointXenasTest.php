<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\Midnight;
use App\Models\DungeonKey;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\APICombatLogControllerCorrectEventsTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CorrectEvents')]
#[Group('NexusPointXenas')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsNexusPointXenasTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::NEXUS_POINT_XENAS->value;
    }

    #[Test]
    public function create_givenNexusPointXenasPreseasonMv5Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('Midnight/midnight_s1_nexus_point_xenas_preseason_mv_5');
    }
}
