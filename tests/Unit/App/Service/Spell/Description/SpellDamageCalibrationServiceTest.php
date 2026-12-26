<?php

namespace Tests\Unit\App\Service\Spell\Description;

use App\Models\Spell\Spell;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\Spell\Description\Dtos\SpellDescriptionValueKind;
use App\Service\Spell\Description\Logging\SpellDamageCalibrationServiceLoggingInterface;
use App\Service\Spell\Description\SpellDamageCalibrationService;
use App\Service\Spell\Description\SpellDamageMultiplierMeasurer;
use App\Service\Wowhead\Exceptions\WowheadRequestRefusedException;
use App\Service\Wowhead\WowheadServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Spell')]
#[Group('Wowhead')]
final class SpellDamageCalibrationServiceTest extends PublicTestCase
{
    /** @var array<int, float> the multipliers written, by spell id */
    private array $written = [];

    /** @var array<int, int> the spells Wowhead was asked about, in order */
    private array $requested = [];

    /**
     * Venom Jet (1300044) was measured before a patch raised every amount.
     */
    #[Test]
    public function calibrate_givenStoredMultiplierIsOutOfDate_returnsItCorrectedWithoutForce(): void
    {
        // Arrange
        $service = $this->createService([1300044 => 24812.5], static fn(): int => 387930, coefficient: 40);

        // Act
        $result = $service->calibrate();

        // Assert
        $this->assertSame([1300044 => 96982.5], $this->written);
        $this->assertSame(1, $result->corrected);
        $this->assertSame(0, $result->measured);
    }

    #[Test]
    public function calibrate_givenOneSampledSpellMoved_returnsEverySpellWithThatMultiplierCorrected(): void
    {
        // Arrange
        $service = $this->createService(array_fill_keys(range(1, 10), 50000.0), static fn(int $spellId): int => $spellId === 10 ? 50000 : 90000);

        // Act
        $result = $service->calibrate();

        // Assert
        $this->assertSame(range(1, 9), collect($this->written)->keys()->sort()->values()->all());
        $this->assertSame(9, $result->corrected);
        $this->assertSame(1, $result->unchanged);
    }

    #[Test]
    public function calibrate_givenSampledSpellsAreRight_returnsAfterThreeRequestsForThatMultiplier(): void
    {
        // Arrange
        $service = $this->createService(array_fill_keys(range(1, 10), 50000.0), static fn(): int => 50000);

        // Act
        $result = $service->calibrate();

        // Assert
        $this->assertSame([1, 10, 6], $this->requested);
        $this->assertSame(3, $result->unchanged);
        $this->assertSame([], $this->written);
    }

    #[Test]
    public function calibrate_givenSpellThatCannotBeMeasured_returnsItReportedAndLeavesItsMultiplier(): void
    {
        // Arrange
        $service = $this->createService([7 => 50000.0], static fn(): string => 'a lot of');

        // Act
        $result = $service->calibrate();

        // Assert
        $this->assertSame([7], $result->unmeasured);
        $this->assertSame([], $this->written);
    }

    #[Test]
    public function calibrate_givenWowheadRefusesARequest_returnsWithoutRequestingAnotherSpell(): void
    {
        // Arrange
        $service = $this->createService([1 => null, 2 => null, 3 => null], static fn(int $spellId): int => $spellId === 2
            ? throw new WowheadRequestRefusedException('HTTP 403')
            : 90000);

        // Act
        $result = $service->calibrate();

        // Assert
        $this->assertTrue($result->refused);
        $this->assertSame([1, 2], $this->requested);
        $this->assertSame([1 => 90000.0], $this->written);
    }

    /**
     * Spiny Shield (1238581): its absorb scales differently from its damage.
     */
    #[Test]
    public function calibrate_givenOnlyTheHealingMultiplierIsOutOfDate_returnsItCorrected(): void
    {
        // Arrange
        $spells = new Collection([new Spell()->forceFill([
            'id'                 => 1238581,
            'description_format' => 'Absorbs %1$s damage and inflicts %2$s Nature damage.',
            'description_values' => [
                ['kind' => SpellDescriptionValueKind::Healing->value, 'text' => '262,180', 'coefficient' => 100],
                ['kind' => SpellDescriptionValueKind::Damage->value, 'text' => '4,849', 'coefficient' => 0.5],
            ],
            'damage_multiplier'  => 96980.0,
            'healing_multiplier' => 26218.0,
        ])]);

        $spellRepository = $this->createMockPublic(SpellRepositoryInterface::class);
        $spellRepository->method('getForDamageCalibration')->willReturn($spells);

        $wowheadService = $this->createStubPublic(WowheadServiceInterface::class);
        $wowheadService->method('getSpellTooltipText')->willReturn('Absorbs 500090 damage and inflicts 4849 Nature damage.');

        $service = new SpellDamageCalibrationService(
            $wowheadService,
            $spellRepository,
            new SpellDamageMultiplierMeasurer(),
            $this->createStubPublic(SpellDamageCalibrationServiceLoggingInterface::class),
        );

        // Assert
        $spellRepository->expects($this->once())->method('updateDamageMultiplier')->with(1238581, 96980.0, 50009.0);

        // Act
        $result = $service->calibrate();

        $this->assertSame(1, $result->corrected);
    }

    /**
     * @param array<int, float|null>      $multipliers the stored multiplier by spell id
     * @param callable(int): (int|string) $shownAmount what Wowhead shows as the spell's damage
     */
    private function createService(array $multipliers, callable $shownAmount, float $coefficient = 10): SpellDamageCalibrationService
    {
        $spells = new Collection();
        foreach ($multipliers as $spellId => $multiplier) {
            $spells->push(new Spell()->forceFill([
                'id'                 => $spellId,
                'description_format' => 'Inflicts %1$s Nature damage.',
                'description_values' => [
                    ['kind' => SpellDescriptionValueKind::Damage->value, 'text' => '1', 'coefficient' => $coefficient],
                ],
                'damage_multiplier' => $multiplier,
            ]));
        }

        $spellRepository = $this->createStubPublic(SpellRepositoryInterface::class);
        $spellRepository->method('getForDamageCalibration')->willReturn($spells);
        $spellRepository->method('updateDamageMultiplier')->willReturnCallback(function (int $spellId, float $multiplier): void {
            $this->written[$spellId] = $multiplier;
        });

        $wowheadService = $this->createStubPublic(WowheadServiceInterface::class);
        $wowheadService->method('getSpellTooltipText')->willReturnCallback(function (int $spellId) use ($shownAmount): string {
            $this->requested[] = $spellId;

            return sprintf('Venom Jet   60 yd range 4 sec cast       Inflicts %s Nature damage.', $shownAmount($spellId));
        });

        return new SpellDamageCalibrationService(
            $wowheadService,
            $spellRepository,
            new SpellDamageMultiplierMeasurer(),
            $this->createStubPublic(SpellDamageCalibrationServiceLoggingInterface::class),
        );
    }
}
