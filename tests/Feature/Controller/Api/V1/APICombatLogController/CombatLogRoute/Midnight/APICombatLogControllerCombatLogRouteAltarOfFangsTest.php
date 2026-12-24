<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController\CombatLogRoute\Midnight;
use App\Models\DungeonKey;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\Api\V1\APICombatLogController\CombatLogRoute\APICombatLogControllerCombatLogRouteTestBase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group('CombatLogRoute')]
#[Group('AltarOfFangs')]
#[Group(Tier::FULL)]
class APICombatLogControllerCombatLogRouteAltarOfFangsTest extends APICombatLogControllerCombatLogRouteTestBase
{
    protected function getDungeonKey(): string
    {
        return DungeonKey::ALTAR_OF_FANGS->value;
    }

    #[Test]
    public function create_givenAltarOfFangsSeason2Json_shouldReturnValidDungeonRoute(): void
    {
        // Arrange
        $postBody = $this->getJsonData('Midnight/midnight_s2_altar_of_fangs', self::FIXTURES_ROOT_DIR);

        // Act
        $responseArr = $this->storeCombatLogRoute($postBody);

        // Assert
        $this->validateResponseStaticData($responseArr);
        $this->validateDungeon($responseArr);
        $this->validatePulls($postBody, $responseArr, 17, 837);
        $this->validateAffixes($responseArr);
        $this->validateBossesResolved($postBody, $responseArr);
    }
}
