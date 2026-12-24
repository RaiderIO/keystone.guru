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
#[Group('OperationFloodgate')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsOperationFloodgateTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::OPERATION_FLOODGATE->value;
    }

    #[Test]
    public function create_givenTwwS2OperationFloodgate8Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('TWW/tww_s2_operation_floodgate_8_mv_3');
    }

    #[Test]
    public function create_givenTwwS3PtrOperationFloodgate7Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('TWW/tww_s3_ptr_operation_floodgate_7');
    }
}
