<?php

namespace Tests\Unit\Tests\Tier;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('TestTier')]
#[Group(Tier::LIGHT)]
final class TierTest extends TestCase
{
    /**
     * @param array<int, string> $groups
     */
    #[Test]
    #[DataProvider('groupsProvider')]
    public function fromGroups_givenGroupsAndDefault_returnsTheDeclaredTierOrTheDefault(array $groups, string $default, string $expected): void
    {
        // Act
        $result = Tier::fromGroups($groups, $default);

        // Assert
        $this->assertSame($expected, $result);
    }

    /**
     * @return array<string, array{array<int, string>, string, string}>
     */
    public static function groupsProvider(): array
    {
        return [
            'undeclared, default full'      => [['Models'], Tier::FULL, Tier::FULL],
            'undeclared, default light'     => [['Models'], Tier::LIGHT, Tier::LIGHT],
            'declared full, default light'  => [['Models', 'full'], Tier::LIGHT, Tier::FULL],
            'declared light, default full'  => [['light', 'Models'], Tier::FULL, Tier::LIGHT],
            'declared twice, class, method' => [['full', 'full'], Tier::LIGHT, Tier::FULL],
        ];
    }

    #[Test]
    public function fromGroups_givenBothTiers_throws(): void
    {
        // Assert
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('declare one tier per test');

        // Act
        Tier::fromGroups([Tier::LIGHT, Tier::FULL]);
    }

    #[Test]
    #[DataProvider('invalidDefaultProvider')]
    public function fromGroups_givenAnInvalidDefault_throws(string $default): void
    {
        // Assert
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Tier::DEFAULT_TIER_VARIABLE);

        // Act
        Tier::fromGroups([], $default);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidDefaultProvider(): array
    {
        return [
            'unset'   => [''],
            'unknown' => ['medium'],
        ];
    }
}
