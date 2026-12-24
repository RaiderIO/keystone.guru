<?php

namespace Tests\Unit\Database\Seeders;

use App\Models\Dungeon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('DatabaseSeeder')]
final class DungeonTransportSeederDataTest extends TestCase
{
    #[Test]
    #[Group(Tier::FULL)]
    public function dungeonTransportsJson_givenTargetDungeon_hasPartnerWithSameLinkKeyInTargetDungeon(): void
    {
        // Arrange
        $filePaths = glob(database_path('seeders/dungeondata/*/*/*/dungeon_transports.json')) ?: [];
        $this->assertNotEmpty($filePaths, 'No dungeon transport seeder files found.');

        /** @var array<string, list<array{id: int, link_key: string|null}>> $transportsByDungeonKey */
        $transportsByDungeonKey = [];
        /** @var list<array{dungeonKey: string, transport: array<string, mixed>}> $crossDungeonTransports */
        $crossDungeonTransports = [];
        foreach ($filePaths as $filePath) {
            $contents = file_get_contents($filePath);
            $this->assertIsString($contents, sprintf('Unable to read %s.', $filePath));

            $dungeonKey = basename(dirname($filePath, 2));
            foreach (json_decode($contents, true, flags: JSON_THROW_ON_ERROR) as $transport) {
                $transportsByDungeonKey[$dungeonKey][] = $transport;
                if ($transport['target_dungeon_id'] !== null) {
                    $crossDungeonTransports[] = ['dungeonKey' => $dungeonKey, 'transport' => $transport];
                }
            }
        }

        // Act
        $errors = [];
        foreach ($crossDungeonTransports as ['dungeonKey' => $dungeonKey, 'transport' => $transport]) {
            $targetDungeonKey = Dungeon::query()->whereKey($transport['target_dungeon_id'])->value('key');
            $partnerIds       = array_column(array_filter(
                $transportsByDungeonKey[$targetDungeonKey] ?? [],
                static fn(array $candidate): bool => $transport['link_key'] !== null && $candidate['link_key'] === $transport['link_key'],
            ), 'id');

            if ($partnerIds === []) {
                $errors[] = sprintf('%s transport %d has no partner with link_key %s in %s', $dungeonKey, $transport['id'], var_export($transport['link_key'], true), var_export($targetDungeonKey, true));
            }
            if ($transport['linked_dungeon_transport_id'] !== null) {
                $errors[] = sprintf('%s transport %d links both in-dungeon and to another dungeon', $dungeonKey, $transport['id']);
            }
        }

        // Assert
        $this->assertNotEmpty($crossDungeonTransports, 'No seeded transport leads to another dungeon.');
        $this->assertSame([], $errors);
    }

    #[Test]
    public function dungeonTransportsJson_givenLinkKey_hasTargetDungeon(): void
    {
        // Arrange
        $filePaths = glob(database_path('seeders/dungeondata/*/*/*/dungeon_transports.json')) ?: [];
        $this->assertNotEmpty($filePaths, 'No dungeon transport seeder files found.');

        $linkedTransportCount = 0;
        $errors               = [];

        // Act
        foreach ($filePaths as $filePath) {
            $contents = file_get_contents($filePath);
            $this->assertIsString($contents, sprintf('Unable to read %s.', $filePath));

            $dungeonKey = basename(dirname($filePath, 2));
            foreach (json_decode($contents, true, flags: JSON_THROW_ON_ERROR) as $transport) {
                if ($transport['link_key'] === null) {
                    continue;
                }

                $linkedTransportCount++;
                if ($transport['target_dungeon_id'] === null) {
                    $errors[] = sprintf('%s transport %d has link_key %s but no target dungeon, so it leads nowhere', $dungeonKey, $transport['id'], $transport['link_key']);
                }
            }
        }

        // Assert
        $this->assertGreaterThan(0, $linkedTransportCount, 'No seeded transport has a link key.');
        $this->assertSame([], $errors);
    }
}
