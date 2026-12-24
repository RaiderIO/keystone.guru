<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\Cata;
use App\Models\DungeonKey;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\APICombatLogControllerCorrectEventsTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CorrectEvents')]
#[Group('Skyreach')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsSkyreachTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::SKYREACH->value;
    }

    #[Test]
    public function create_givenMidnightS1SkyreachPreseasonJson_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('Cata/midnight_s1_skyreach_preseason');
    }
}
