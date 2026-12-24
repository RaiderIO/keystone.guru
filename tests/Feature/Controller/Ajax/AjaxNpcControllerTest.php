<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Translation\Translation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ActsAsNonAdmin;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Npc')]
#[Group(Tier::FULL)]
final class AjaxNpcControllerTest extends AjaxPublicTestCase
{
    use ProvidesDungeon;
    use ActsAsNonAdmin;

    private const int NPC_ID = 999999901;

    #[Test]
    public function get_givenNpcHasEnemiesOnAnOlderMappingVersion_onlyCountsEnemiesOnTheLatestMappingVersion(): void
    {
        // Arrange
        [$dungeon, $existingMappingVersion] = $this->findDungeon();
        $floorId                            = $dungeon->floors()->where('facade', false)->value('id');

        $newMappingVersion = null;
        $npc               = null;
        $translation       = null;

        try {
            $newMappingVersion = $this->createNewerMappingVersion($dungeon, $existingMappingVersion);

            $npc = Npc::create([
                'id'                => self::NPC_ID,
                'classification_id' => 1,
                'npc_type_id'       => 1,
                'npc_class_id'      => 1,
                'display_id'        => null,
                'name'              => sprintf('npc.%d.name', self::NPC_ID),
                'aggressiveness'    => NpcAggressiveness::Aggressive,
                'dangerous'         => 0,
                'truesight'         => 0,
            ]);
            $npc->dungeons()->attach($dungeon->id);
            // The admin NPC datatable filters on the translated name (see NameColumnHandler), so a
            // test NPC without a translation is silently excluded from every result page.
            $translation = Translation::create([
                'locale'      => 'en_US',
                'key'         => $npc->name,
                'translation' => 'Test NPC for enemy count',
            ]);

            // Two enemies on the older mapping version - these must not be counted
            $this->createEnemy($existingMappingVersion->id, $floorId);
            $this->createEnemy($existingMappingVersion->id, $floorId);
            // One enemy on the latest mapping version - this is the only one that should be counted
            $this->createEnemy($newMappingVersion->id, $floorId);

            // Act
            $response = $this->get(sprintf('/ajax/admin/npc?%s', http_build_query([
                'draw'    => 1,
                'start'   => 0,
                'length'  => 100000,
                'columns' => [
                    [
                        'data'       => 0,
                        'name'       => 'name',
                        'searchable' => 'true',
                        'orderable'  => 'true',
                        'search'     => ['value' => '', 'regex' => 'false'],
                    ],
                ],
                'search' => ['value' => '', 'regex' => 'false'],
            ])));

            // Assert
            $response->assertOk();

            /** @var array<int, array<string, mixed>> $data */
            $data = $response->json('data');
            $row  = null;
            foreach ($data as $candidate) {
                if ($candidate['id'] === self::NPC_ID) {
                    $row = $candidate;

                    break;
                }
            }
            $this->assertNotNull($row, 'The test NPC should be present in the admin NPC datatable result.');
            $this->assertSame(1, $row['enemy_count'], 'Enemy count must only reflect the latest mapping version, not every mapping version ever created.');
        } finally {
            Enemy::where('npc_id', self::NPC_ID)->delete();
            if ($npc !== null) {
                $npc->dungeons()->detach($dungeon->id);
                $npc->delete();
            }
            if ($translation !== null) {
                $translation->delete();
            }
            if ($newMappingVersion !== null) {
                $newMappingVersion->delete();
            }
        }
    }

    #[Test]
    #[DataProvider('localizedNpcNameProvider')]
    public function get_givenNonEnglishLocale_returnsNpcNameInThatLocaleOrEnglish(string $localizedName, string $expectedName): void
    {
        // Arrange
        [$dungeon] = $this->findDungeon();

        $npc          = null;
        $translations = collect();

        try {
            $npc = Npc::create([
                'id'                => self::NPC_ID,
                'classification_id' => 1,
                'npc_type_id'       => 1,
                'npc_class_id'      => 1,
                'display_id'        => null,
                'name'              => sprintf('npc.%d.name', self::NPC_ID),
                'aggressiveness'    => NpcAggressiveness::Aggressive,
                'dangerous'         => 0,
                'truesight'         => 0,
            ]);
            $npc->dungeons()->attach($dungeon->id);
            $translations->push(Translation::create(['locale' => 'en_US', 'key' => $npc->name, 'translation' => 'English Admin Npc']));
            $translations->push(Translation::create(['locale' => 'de_DE_ai', 'key' => $npc->name, 'translation' => $localizedName]));

            // Act
            $response = $this->get(sprintf('/ajax/admin/npc?%s', http_build_query([
                'draw'    => 1,
                'start'   => 0,
                'length'  => 100000,
                'lang'    => 'de_DE_ai',
                'columns' => [
                    [
                        'data'       => 0,
                        'name'       => 'name',
                        'searchable' => 'true',
                        'orderable'  => 'true',
                        'search'     => ['value' => '', 'regex' => 'false'],
                    ],
                ],
                'search' => ['value' => '', 'regex' => 'false'],
            ])));

            // Assert
            $response->assertOk();
            /** @var list<array<string, mixed>> $rows */
            $rows  = $response->json('data');
            $names = array_column($rows, 'name', 'id');
            $this->assertArrayHasKey(self::NPC_ID, $names);
            $this->assertSame($expectedName, $names[self::NPC_ID]);
        } finally {
            if ($npc !== null) {
                $npc->dungeons()->detach($dungeon->id);
                $npc->delete();
            }
            Translation::query()->whereIn('id', $translations->pluck('id'))->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function localizedNpcNameProvider(): array
    {
        return [
            'translated'   => ['Deutscher Admin-Npc', 'Deutscher Admin-Npc'],
            'untranslated' => ['', 'English Admin Npc'],
        ];
    }

    #[Test]
    public function get_givenNonAdminUser_returnsForbiddenWithoutNpcData(): void
    {
        // Arrange
        $this->actingAs($this->findNonAdminUser());

        // Act
        $response = $this->getJson(sprintf('/ajax/admin/npc?%s', http_build_query([
            'draw'   => 1,
            'start'  => 0,
            'length' => 10,
        ])));

        // Assert
        $this->assertRefusedByRoleMiddleware($response);
        $response->assertJsonMissingPath('data');
    }

    private function createEnemy(int $mappingVersionId, int $floorId): Enemy
    {
        return Enemy::create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'npc_id'             => self::NPC_ID,
            'mdt_id'             => null,
            'faction'            => MapObjectFaction::Any,
            'lat'                => -100.0,
            'lng'                => 100.0,
        ]);
    }

    private function createNewerMappingVersion(Dungeon $dungeon, MappingVersion $existing): MappingVersion
    {
        return MappingVersion::create([
            'game_version_id'                 => $existing->game_version_id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => $existing->version + 1000,
            'enemy_forces_required'           => $existing->enemy_forces_required,
            'enemy_forces_required_teeming'   => $existing->enemy_forces_required_teeming,
            'enemy_forces_shrouded'           => $existing->enemy_forces_shrouded,
            'enemy_forces_shrouded_zul_gamux' => $existing->enemy_forces_shrouded_zul_gamux,
            'timer_max_seconds'               => $existing->timer_max_seconds,
            'facade_enabled'                  => false,
        ]);
    }
}
