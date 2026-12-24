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
#[Group('CityOfThreads')]
#[Group(Tier::FULL)]
class APICombatLogControllerCorrectEventsCityOfThreadsTest extends APICombatLogControllerCorrectEventsTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::CITY_OF_THREADS->value;
    }

    #[Test]
    public function create_givenCityOfThreads5Json_shouldReturnCorrectedJsonData(): void
    {
        $this->executeTest('TWW/tww_s1_city_of_threads_5');
    }
}
