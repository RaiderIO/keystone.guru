<?php

namespace Tests\Unit\App\Service\CombatLog\Dtos;

use App\Service\CombatLog\Dtos\CombatLogRunContext;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
final class CombatLogRunContextTest extends PublicTestCase
{
    #[Test]
    public function serialize_givenARunContext_returnsOnlyThePropertiesEveryDeployedWorkerDeclares(): void
    {
        // Act
        $payload = serialize(new CombatLogRunContext(12, [9, 10]));

        // Assert
        $this->assertSame(
            'O:46:"App\Service\CombatLog\Dtos\CombatLogRunContext":2:{s:8:"keyLevel";i:12;s:8:"affixIds";a:2:{i:0;i:9;i:1;i:10;}}',
            $payload,
        );
    }
}
