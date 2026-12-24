<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\TWW;

use App\Models\DungeonKey;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\APICombatLogControllerCorrectEventsTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CorrectEvents')]
#[Group('CinderbrewMeadery')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsCinderbrewMeaderyTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::CINDERBREW_MEADERY->value;
    }

    #[Test]
    public function create_givenCinderbrewMeadery9Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('TWW/tww_s2_cinderbrew_meadery_9');
    }
}
