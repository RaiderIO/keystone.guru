<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\BFA;

use App\Models\DungeonKey;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\APICombatLogControllerCorrectEventsTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CorrectEvents')]
#[Group('SiegeOfBoralus')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsSiegeOfBoralusTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::SIEGE_OF_BORALUS->value;
    }

    #[Test]
    public function create_givenSiegeOfBoralus5Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('BFA/tww_s1_siege_of_boralus_5');
    }
}
