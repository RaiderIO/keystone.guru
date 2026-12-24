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
#[Group('MistsOfTirnaScithe')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsMistsOfTirnaScitheTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::MISTS_OF_TIRNA_SCITHE->value;
    }

    #[Test]
    public function create_givenMistsOfTirnaScithe5Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('SL/tww_s1_mists_of_tirna_scithe_5');
    }
}
