<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\CombatLog\CombatLogParsingCriterion;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Repositories\Database\CombatLog\CombatLogParsingCriterionRepository;
use App\Service\CombatLog\Dtos\CombatLogParsingCriterionCheck;
use App\Service\CombatLog\Dtos\KeyLevelBand;
use App\Service\CombatLog\Dtos\PollingBudgetWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('CombatLogParsingCriterionRepository')]
#[Group(Tier::FULL)]
final class CombatLogParsingCriterionRepositoryTest extends PublicTestCase
{
    /** A combat log version of these tests' own, so that no other row can match. */
    private const int VERSION = 990_001;

    private const int MODEL_ID = 999_911;

    private const string DATE = '2001-02-03';

    private CombatLogParsingCriterionRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new CombatLogParsingCriterionRepository();
        $this->beforeApplicationDestroyed(static function (): void {
            CombatLogParsingCriterion::query()
                ->whereIn('combat_log_version', [self::VERSION, self::VERSION + 1])
                ->delete();
        });
    }

    #[Test]
    public function firstOrCreateForDate_givenNoRow_returnsANewRowWithTheThreshold(): void
    {
        // Act
        $result = $this->repository->firstOrCreateForDate(self::VERSION, $this->criterion(), self::DATE, 42);

        // Assert
        $this->assertTrue($result->wasRecentlyCreated);
        $row = CombatLogParsingCriterion::query()->findOrFail($result->id);
        $this->assertSame(
            [self::VERSION, Dungeon::class, self::MODEL_ID, 2, 6, self::DATE, 0, 42],
            [
                $row->combat_log_version,
                $row->model_class,
                $row->model_id,
                $row->mythic_level_min,
                $row->mythic_level_max,
                $row->date->toDateString(),
                $row->count,
                $row->threshold,
            ],
        );
    }

    #[Test]
    public function firstOrCreateForDate_givenAnExistingRow_returnsItUnchanged(): void
    {
        // Arrange
        $row = $this->createCriterion(['count' => 7, 'threshold' => 10]);

        // Act
        $result = $this->repository->firstOrCreateForDate(self::VERSION, $this->criterion(), self::DATE, 42);

        // Assert
        $this->assertSame([$row->id, 7, 10], [$result->id, $result->count, $result->threshold]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('otherCriterionProvider')]
    public function firstOrCreateForDate_givenOnlyARowOfAnotherCriterion_returnsANewRow(array $attributes): void
    {
        // Arrange
        $row = $this->createCriterion($attributes);

        // Act
        $result = $this->repository->firstOrCreateForDate(self::VERSION, $this->criterion(), self::DATE, 42);

        // Assert
        $this->assertNotSame($row->id, $result->id);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('otherCriterionProvider')]
    public function decrementCount_givenRowsOfOtherCriteria_decrementsOnlyItsOwn(array $attributes): void
    {
        // Arrange
        $row      = $this->createCriterion(['count' => 5]);
        $otherRow = $this->createCriterion(array_merge(['count' => 5], $attributes));

        // Act
        $result = $this->repository->decrementCount(self::VERSION, $this->criterion(), self::DATE);

        // Assert
        $this->assertSame([1, 4, 5], [$result, $row->refresh()->count, $otherRow->refresh()->count]);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function otherCriterionProvider(): array
    {
        return [
            'another combat log version' => [['combat_log_version' => self::VERSION + 1]],
            'another model class'        => [['model_class' => Npc::class]],
            'another model'              => [['model_id' => self::MODEL_ID + 1]],
            'another lower bound'        => [['mythic_level_min' => 3]],
            'another upper bound'        => [['mythic_level_max' => 7]],
            'the open ended band'        => [['mythic_level_max' => null]],
            'another date'               => [['date' => '2001-02-04']],
        ];
    }

    #[Test]
    public function decrementCount_givenACountOfZero_updatesNothing(): void
    {
        // Arrange
        $row = $this->createCriterion(['count' => 0]);

        // Act
        $result = $this->repository->decrementCount(self::VERSION, $this->criterion(), self::DATE);

        // Assert
        $this->assertSame([0, 0], [$result, $row->refresh()->count]);
    }

    #[Test]
    public function findLatestThreshold_givenSeveralRows_returnsThatOfTheNewestInTheBand(): void
    {
        // Arrange - every row below the first two is newer, and belongs to something else
        $this->createCriterion(['date' => '2001-02-01', 'threshold' => 10]);
        $this->createCriterion(['date' => '2001-02-02', 'threshold' => 20]);
        $this->createCriterion(['date' => '2001-02-05', 'threshold' => 30, 'mythic_level_max' => null]);
        $this->createCriterion(['date' => '2001-02-05', 'threshold' => 40, 'mythic_level_min' => 3]);
        $this->createCriterion(['date' => '2001-02-05', 'threshold' => 50, 'model_id' => self::MODEL_ID + 1]);
        $this->createCriterion(['date' => '2001-02-05', 'threshold' => 60, 'model_class' => Npc::class]);

        // Act
        $result = $this->repository->findLatestThreshold(Dungeon::class, self::MODEL_ID, 2);

        // Assert
        $this->assertSame(20, $result);
    }

    #[Test]
    public function findLatestThreshold_givenNoRow_returnsNull(): void
    {
        // Act
        $result = $this->repository->findLatestThreshold(Dungeon::class, self::MODEL_ID, 2);

        // Assert
        $this->assertNull($result);
    }

    #[Test]
    public function getModelIdsAtCeiling_givenHalfTheBudgetReleased_returnsTheModelsThatSpentIt(): void
    {
        // Arrange - 5 of 10 is at the ceiling halfway the day, 4 of 10 is not
        $atCeiling = ['count' => 5, 'threshold' => 10];
        $this->createCriterion($atCeiling);
        $this->createCriterion(['model_id' => self::MODEL_ID + 1, 'count' => 4, 'threshold' => 10]);
        $this->createCriterion(array_merge($atCeiling, ['model_id' => self::MODEL_ID + 2, 'combat_log_version' => self::VERSION + 1]));
        $this->createCriterion(array_merge($atCeiling, ['model_id' => self::MODEL_ID + 3, 'model_class' => Npc::class]));
        $this->createCriterion(array_merge($atCeiling, ['model_id' => self::MODEL_ID + 4, 'mythic_level_min' => 3]));
        $this->createCriterion(array_merge($atCeiling, ['model_id' => self::MODEL_ID + 5, 'mythic_level_max' => 7]));
        $this->createCriterion(array_merge($atCeiling, ['model_id' => self::MODEL_ID + 6, 'date' => '2001-02-04']));

        // Act
        $result = $this->repository->getModelIdsAtCeiling(
            self::VERSION,
            Dungeon::class,
            new KeyLevelBand(2, 6),
            new PollingBudgetWindow(1, 2),
            self::DATE,
        );

        // Assert
        $this->assertSame([self::MODEL_ID], $result->all());
    }

    #[Test]
    public function resetCounts_givenRowsOfTwoDates_resetsOnlyTheGivenDate(): void
    {
        // Arrange
        $row      = $this->createCriterion(['count' => 5]);
        $otherRow = $this->createCriterion(['count' => 5, 'date' => '2001-02-04']);

        // Act
        $result = $this->repository->resetCounts(self::DATE);

        // Assert
        $this->assertSame([1, 0, 5], [$result, $row->refresh()->count, $otherRow->refresh()->count]);
    }

    private function criterion(): CombatLogParsingCriterionCheck
    {
        return new CombatLogParsingCriterionCheck(Dungeon::class, self::MODEL_ID, new KeyLevelBand(2, 6));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createCriterion(array $attributes = []): CombatLogParsingCriterion
    {
        return CombatLogParsingCriterion::factory()
            ->forDungeon(self::MODEL_ID, self::VERSION)
            ->create(array_merge(['date' => self::DATE], $attributes));
    }
}
