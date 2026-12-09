<?php

namespace Tests\Unit\App\Models\Computed;

use App\Models\File;
use App\Models\LiveSession\LiveSession;
use App\Models\Notification\UserNotification;
use App\Models\Npc\NpcClass;
use App\Models\Patreon\PatreonUserLink;
use App\Models\SimulationCraft\SimulationCraftRaidEventsOptions;
use App\Models\Spell\SpellEffect;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;

#[Group('Models')]
final class ModelComputedMethodsTest extends PublicTestCase
{
    #[Test]
    public function getFullPath_givenLocalDisk_returnsPathOnThatDisk(): void
    {
        // Arrange
        $file = new File();
        $file->setRawAttributes(['disk' => 'local', 'path' => 'uploads/icon.png']);

        // Act
        $result = $file->getFullPath();

        // Assert
        $this->assertSame(Storage::disk('local')->path('uploads/icon.png'), $result);
    }

    #[Test]
    public function getFullPath_givenNonLocalDisk_throwsRuntimeException(): void
    {
        // Arrange
        $file = new File();
        $file->setRawAttributes(['disk' => 's3_user_uploads', 'path' => 'uploads/icon.png']);

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('getFullPath() is only available for local disks.');

        // Act
        $file->getFullPath();
    }

    #[Test]
    public function getExpiresInHoursSeconds_givenNoExpiry_returnsNull(): void
    {
        // Arrange
        $liveSession = new LiveSession();
        $liveSession->setRawAttributes(['expires_at' => null]);

        // Act
        $result = $liveSession->getExpiresInHoursSeconds();

        // Assert
        $this->assertNull($result);
    }

    #[Test]
    public function getExpiresInHoursSeconds_givenExpiryInTwoHours_returnsShortAbsoluteDuration(): void
    {
        // Arrange
        Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00'));
        $liveSession = new LiveSession();
        $liveSession->setRawAttributes(['expires_at' => '2026-01-01 14:00:00']);

        try {
            // Act
            $result = $liveSession->getExpiresInHoursSeconds();

            // Assert
            $this->assertSame('2h', $result);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    #[DataProvider('isRead_dataProvider')]
    public function isRead_givenReadAt_returnsWhetherItIsSet(?string $readAt, bool $expected): void
    {
        // Arrange
        $userNotification = new UserNotification();
        $userNotification->setRawAttributes(['read_at' => $readAt]);

        // Act
        $result = $userNotification->isRead();

        // Assert
        $this->assertSame($expected, $result);
    }

    /** @return array<string, array{0: string|null, 1: bool}> */
    public static function isRead_dataProvider(): array
    {
        return [
            'unread' => [null, false],
            'read'   => ['2026-01-01 12:00:00', true],
        ];
    }

    #[Test]
    #[DataProvider('isExpired_dataProvider')]
    public function isExpired_givenExpiresAt_returnsWhetherItIsPast(string $expiresAt, bool $expected): void
    {
        // Arrange
        Carbon::setTestNow(Carbon::parse('2026-01-01 12:00:00'));
        $patreonUserLink = new PatreonUserLink();
        $patreonUserLink->setRawAttributes(['expires_at' => $expiresAt]);

        try {
            // Act
            $result = $patreonUserLink->isExpired();

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            Carbon::setTestNow();
        }
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function isExpired_dataProvider(): array
    {
        return [
            'expired yesterday' => ['2025-12-31 12:00:00', true],
            'expires tomorrow'  => ['2026-01-02 12:00:00', false],
        ];
    }

    #[Test]
    #[DataProvider('hasAffix_dataProvider')]
    public function hasAffix_givenAffixList_returnsWhetherAffixIsInIt(string $affixes, string $affix, bool $expected): void
    {
        // Arrange
        $options = new SimulationCraftRaidEventsOptions();
        $options->setRawAttributes(['affix' => $affixes]);

        // Act
        $result = $options->hasAffix($affix);

        // Assert
        $this->assertSame($expected, $result);
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public static function hasAffix_dataProvider(): array
    {
        return [
            'only listed affix'     => [SimulationCraftRaidEventsOptions::AFFIX_FORTIFIED, SimulationCraftRaidEventsOptions::AFFIX_FORTIFIED, true],
            'second of two affixes' => ['fortified,tyrannical', SimulationCraftRaidEventsOptions::AFFIX_TYRANNICAL, true],
            'affix not listed'      => [SimulationCraftRaidEventsOptions::AFFIX_FORTIFIED, SimulationCraftRaidEventsOptions::AFFIX_TYRANNICAL, false],
            'substring is no match' => ['fortified', 'fort', false],
        ];
    }

    #[Test]
    #[DataProvider('points_dataProvider')]
    public function getMinPoints_givenBasePointsAndVariance_returnsLowestRoll(float $basePoints, float $variance, float $expectedMin, float $expectedMax): void
    {
        // Arrange
        $spellEffect = new SpellEffect();
        $spellEffect->setRawAttributes(['base_points' => $basePoints, 'variance' => $variance]);

        // Act
        $result = $spellEffect->getMinPoints();

        // Assert
        $this->assertEqualsWithDelta($expectedMin, $result, 0.0001);
    }

    #[Test]
    #[DataProvider('points_dataProvider')]
    public function getMaxPoints_givenBasePointsAndVariance_returnsHighestRoll(float $basePoints, float $variance, float $expectedMin, float $expectedMax): void
    {
        // Arrange
        $spellEffect = new SpellEffect();
        $spellEffect->setRawAttributes(['base_points' => $basePoints, 'variance' => $variance]);

        // Act
        $result = $spellEffect->getMaxPoints();

        // Assert
        $this->assertEqualsWithDelta($expectedMax, $result, 0.0001);
    }

    /** @return array<string, array{0: float, 1: float, 2: float, 3: float}> */
    public static function points_dataProvider(): array
    {
        return [
            'no variance'   => [1000.0, 0.0, 1000.0, 1000.0],
            'ten percent'   => [1000.0, 0.1, 950.0, 1050.0],
            'full variance' => [200.0, 1.0, 100.0, 300.0],
        ];
    }

    #[Test]
    #[DataProvider('getNameKeyAttribute_dataProvider')]
    public function getNameKeyAttribute_givenName_returnsLowercasedName(string $name, string $expected): void
    {
        // Arrange
        $npcClass = new NpcClass();
        $npcClass->setRawAttributes(['name' => $name]);

        // Act
        $result = $npcClass->name_key;

        // Assert
        $this->assertSame($expected, $result);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function getNameKeyAttribute_dataProvider(): array
    {
        return [
            'capitalised'   => ['Melee', 'melee'],
            'mixed case'    => ['RangedCaster', 'rangedcaster'],
            'already lower' => ['healer', 'healer'],
        ];
    }
}
