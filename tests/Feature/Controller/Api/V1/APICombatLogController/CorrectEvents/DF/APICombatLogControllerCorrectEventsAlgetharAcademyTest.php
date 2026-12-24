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
#[Group('AlgetharAcademy')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsAlgetharAcademyTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::ALGETH_AR_ACADEMY->value;
    }

    #[Test]
    public function create_givenAlgetharAcademyBuntenNoRoster16Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('DF/df_s4_algethar_academy_bunten_no_roster_16_mv_9');
    }
}
