<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\WotLK;
use App\Models\DungeonKey;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\APICombatLogControllerCorrectEventsTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CorrectEvents')]
#[Group('PitOfSaron')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsPitOfSaronTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::PIT_OF_SARON->value;
    }

    #[Test]
    public function create_givenMidnightS1PitOfSaron13Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('WotLK/midnight_s1_pit_of_saron_13');
    }
}
