<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Speedrun\DungeonSpeedrunDifficulty;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Dungeon')]
#[Group(Tier::FULL)]
final class DungeonControllerSaveNewTest extends PublicTestCase
{
    #[Test]
    public function savenew_givenAnUnusedDungeonKey_returnsRedirectToEditAndStoresTheDungeonOnItsExpansionWithAChangeLog(): void
    {
        // Arrange
        $unusedKeys = array_values(array_diff(Dungeon::allKeys(), Dungeon::query()->pluck('key')->all()));
        $this->assertNotEmpty($unusedKeys, 'Every known dungeon key is seeded - pick another way to reach savenew.');
        $key                    = $unusedKeys[0];
        $mapId                  = max(9_000_000, (int)Dungeon::query()->max('map_id') + 1);
        $lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');
        $dungeonId              = null;

        try {
            // Act
            $response = $this->actingAs(User::findOrFail(1))->post(route('admin.dungeon.savenew'), [
                'name'                  => 'Test Dungeon - savenew',
                'abbreviation'          => 'TDSN',
                'key'                   => $key,
                'slug'                  => sprintf('test-dungeon-savenew-%s', $key),
                'zone_id'               => $mapId,
                'map_id'                => $mapId,
                'mdt_id'                => 0,
                'speedrun_enabled'      => 1,
                'speedrun_difficulties' => [1],
            ]);

            // Assert
            /** @var Dungeon|null $dungeon */
            $dungeon   = Dungeon::query()->where('key', $key)->first();
            $dungeonId = $dungeon?->id;
            $this->assertNotNull($dungeon);
            $this->assertSame('Test Dungeon - savenew', $dungeon->name);
            $this->assertSame('TDSN', $dungeon->abbreviation);
            $this->assertSame($mapId, $dungeon->map_id);
            $this->assertSame(Expansion::query()->where('key', Dungeon::findExpansionByKey($key))->value('id'), $dungeon->expansion_id);
            $this->assertFalse((bool)$dungeon->active);
            $this->assertSame([1], DungeonSpeedrunDifficulty::query()->where('dungeon_id', $dungeonId)->pluck('difficulty')->map(static fn(mixed $difficulty): int => (int)$difficulty)->all());
            $response->assertRedirect(route('admin.dungeon.edit', ['dungeon' => $dungeon]));
            $this->assertTrue(MappingChangeLog::query()
                ->where('id', '>', $lastMappingChangeLogId)
                ->where('model_class', Dungeon::class)
                ->where('model_id', $dungeonId)
                ->exists());
        } finally {
            $dungeonId ??= Dungeon::query()->where('key', $key)->value('id');
            if ($dungeonId !== null) {
                DungeonSpeedrunDifficulty::query()->where('dungeon_id', $dungeonId)->delete();
                // Dungeon::boot() refuses `deleting`, so only the query builder can remove the row
                Dungeon::query()->whereKey($dungeonId)->delete();
            }
            MappingChangeLog::query()->where('id', '>', $lastMappingChangeLogId)->delete();
        }
    }
}
