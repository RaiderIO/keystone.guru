<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\DF;

use App\Models\DungeonKey;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\APICombatLogControllerCorrectEventsTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CorrectEvents')]
#[Group('TheNokhudOffensive')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsTheNokhudOffensiveTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::THE_NOKHUD_OFFENSIVE->value;
    }

    #[Test]
    public function create_givenTheNokhudOffensiveNoRoster14Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('DF/df_s4_the_nokhud_offensive_no_roster_14');
    }

    #[Test]
    public function create_givenTheNokhudOffensiveNoRoster8Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('DF/df_s4_the_nokhud_offensive_no_roster_8');
    }
}
