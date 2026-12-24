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
#[Group('TheRookery')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsTheRookeryTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::THE_ROOKERY->value;
    }

    #[Test]
    public function create_givenTheRookery13Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('TWW/tww_s2_the_rookery_13');
    }
}
