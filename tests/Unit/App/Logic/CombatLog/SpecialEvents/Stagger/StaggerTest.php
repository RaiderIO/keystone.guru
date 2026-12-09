<?php

namespace Tests\Unit\App\Logic\CombatLog\SpecialEvents\Stagger;

use App\Logic\CombatLog\CombatLogEntry;
use App\Logic\CombatLog\CombatLogVersion;
use App\Logic\CombatLog\SpecialEvents\StaggerBase;
use App\Logic\CombatLog\SpecialEvents\StaggerClear;
use App\Logic\CombatLog\SpecialEvents\StaggerPrevented;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('SpecialEvent')]
#[Group('Stagger')]
final class StaggerTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('parseEvent_givenStaggerEvent_returnsSourceAndAmount_dataProvider')]
    public function parseEvent_givenStaggerEvent_returnsSourceAndAmount(
        int    $combatLogVersion,
        string $rawEvent,
        string $expectedClass,
        string $expectedSourceGuid,
        float  $expectedAmount,
    ): void {
        // Arrange
        $combatLogEntry = new CombatLogEntry($rawEvent);

        // Act
        $parsedEvent = $combatLogEntry->parseEvent([], $combatLogVersion);

        // Assert
        Assert::assertInstanceOf(StaggerBase::class, $parsedEvent);
        Assert::assertSame($expectedClass, $parsedEvent::class);
        Assert::assertSame($expectedSourceGuid, $parsedEvent->getSourceGuid()?->getGuid());
        Assert::assertEqualsWithDelta($expectedAmount, $parsedEvent->getAmount(), 0.0001);
    }

    /**
     * @return array<string, array<string, float|int|string>>
     */
    public static function parseEvent_givenStaggerEvent_returnsSourceAndAmount_dataProvider(): array
    {
        return [
            'Clear' => [
                'combatLogVersion'   => CombatLogVersion::RETAIL_11_0_2,
                'rawEvent'           => '8/14/2024 23:32:54.6402  STAGGER_CLEAR,Player-4184-00C9CE4F,81892.343750',
                'expectedClass'      => StaggerClear::class,
                'expectedSourceGuid' => 'Player-4184-00C9CE4F',
                'expectedAmount'     => 81892.34375,
            ],
            'Prevented, before 11.1.0' => [
                'combatLogVersion'   => CombatLogVersion::RETAIL_11_0_2,
                'rawEvent'           => '8/27/2024 20:59:34.5502  STAGGER_PREVENTED,Player-1084-0A912E3E,76280.429688',
                'expectedClass'      => StaggerPrevented::class,
                'expectedSourceGuid' => 'Player-1084-0A912E3E',
                'expectedAmount'     => 76280.429688,
            ],
            'Prevented, 11.1.0 and up' => [
                'combatLogVersion'   => CombatLogVersion::RETAIL_11_1_0,
                'rawEvent'           => '3/11/2025 19:41:15.9521  STAGGER_PREVENTED,Player-1084-0A912E3E,451253,171505.781250',
                'expectedClass'      => StaggerPrevented::class,
                'expectedSourceGuid' => 'Player-1084-0A912E3E',
                'expectedAmount'     => 171505.78125,
            ],
        ];
    }
}
