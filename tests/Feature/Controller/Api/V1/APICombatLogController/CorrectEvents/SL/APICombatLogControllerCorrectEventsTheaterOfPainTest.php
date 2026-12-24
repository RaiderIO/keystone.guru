<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\SL;

use App\Models\DungeonKey;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\Api\V1\APICombatLogController\CorrectEvents\APICombatLogControllerCorrectEventsTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CorrectEvents')]
#[Group('TheaterOfPain')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsTheaterOfPainTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::THEATER_OF_PAIN->value;
    }

    #[Test]
    public function create_givenTheaterOfPain14Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('SL/tww_s2_ptr_theater_of_pain_14');
    }
}
