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
#[Group('TazaveshSoLeahsGambit')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsTazaveshSoLeahsGambitTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::TAZAVESH_SO_LEAHS_GAMBIT->value;
    }

    #[Test]
    public function create_givenTazaveshSoLeahsGambit7Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('SL/tww_s3_ptr_tazavesh_so_leahs_gambit_7');
    }
}
