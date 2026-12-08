<?php

namespace Tests\Unit\App\Models;

use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Models\DungeonTransport;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\EnemyPatrol;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MapObjectTeeming;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The enum-like columns read as backed enums, while everything that serializes the model (map context, broadcasts,
 * API resources, mapping:save) keeps seeing the stored string.
 */
#[Group('Models')]
final class EnumCastColumnsTest extends PublicTestCase
{
    /**
     * @param class-string<Model> $modelClass
     */
    #[Test]
    #[DataProvider('enumCastColumnProvider')]
    public function getAttribute_givenAStoredValue_returnsTheEnumCase(string $modelClass, string $column, string $storedValue, BackedEnum $expectedCase): void
    {
        // Arrange
        $model = new $modelClass();
        $model->setRawAttributes([$column => $storedValue]);

        // Act
        $result = $model->getAttribute($column);

        // Assert
        $this->assertSame($expectedCase, $result);
    }

    /**
     * @param class-string<Model> $modelClass
     */
    #[Test]
    #[DataProvider('enumCastColumnProvider')]
    public function attributesToArray_givenAStoredValue_returnsTheStoredString(string $modelClass, string $column, string $storedValue, BackedEnum $expectedCase): void
    {
        // Arrange
        $model = new $modelClass();
        $model->setRawAttributes([$column => $storedValue]);

        // Act
        $result = $model->attributesToArray();

        // Assert
        $this->assertSame($storedValue, $result[$column]);
    }

    /**
     * @return array<string, array{class-string<Model>, string, string, BackedEnum}>
     */
    public static function enumCastColumnProvider(): array
    {
        return [
            'enemy seasonal_type'       => [Enemy::class, 'seasonal_type', 'shrouded_zul_gamux', EnemySeasonalType::ShroudedZulGamux],
            'enemy teeming'             => [Enemy::class, 'teeming', 'visible', MapObjectTeeming::Visible],
            'enemy faction'             => [Enemy::class, 'faction', 'horde', MapObjectFaction::Horde],
            'enemy pack teeming'        => [EnemyPack::class, 'teeming', 'hidden', MapObjectTeeming::Hidden],
            'enemy pack faction'        => [EnemyPack::class, 'faction', 'alliance', MapObjectFaction::Alliance],
            'enemy patrol teeming'      => [EnemyPatrol::class, 'teeming', 'visible', MapObjectTeeming::Visible],
            'enemy patrol faction'      => [EnemyPatrol::class, 'faction', 'any', MapObjectFaction::Any],
            'dungeon transport faction' => [DungeonTransport::class, 'faction', 'horde', MapObjectFaction::Horde],
            'thumbnail job status'      => [DungeonRouteThumbnailJob::class, 'status', 'completed', DungeonRouteThumbnailJobStatus::Completed],
        ];
    }
}
