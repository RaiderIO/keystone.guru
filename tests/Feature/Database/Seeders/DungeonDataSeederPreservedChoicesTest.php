<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\Spell\Spell;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DungeonDataSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Whose choice to show or hide a spell a seed keeps: the one in the file or the one made in this environment.
 */
#[Group('DungeonDataSeeder')]
#[Group('DuplicateSpells')]
#[Group(Tier::FULL)]
final class DungeonDataSeederPreservedChoicesTest extends PublicTestCase
{
    use CreatesSpell;

    private const string LIVE_CHOSEN_AT = '2026-12-25 12:00:00';

    #[Test]
    #[DataProvider('preserveChoices_givenChoiceInFileAndLive_keepsTheLatest_dataProvider')]
    public function preserveChoices_givenChoiceInFileAndLive_keepsTheLatest(?string $fileChosenAt, bool $expectedHidden, string $expectedChosenAt): void
    {
        // Arrange - the live table shows the spell, the file hides it
        $spell     = $this->createSpell(['hidden_on_map' => false, 'visibility_set_by_admin_at' => self::LIVE_CHOSEN_AT]);
        $tempTable = DatabaseSeeder::getTempTableName(Spell::class);
        // Temporary, so it neither commits the connection's transaction nor is seen by a seed in another process
        DB::statement(sprintf('CREATE TEMPORARY TABLE %s LIKE spells', $tempTable));

        try {
            DB::table($tempTable)->insert(array_merge($spell->refresh()->getAttributes(), [
                'hidden_on_map'              => true,
                'visibility_set_by_admin_at' => $fileChosenAt,
            ]));

            // Act
            new ReflectionMethod(DungeonDataSeeder::class, 'preserveChoices')->invoke(new DungeonDataSeeder());

            // Assert
            $row = DB::table($tempTable)->where('id', $spell->id)->first();
            $this->assertNotNull($row);
            $this->assertSame($expectedHidden, (bool)$row->hidden_on_map);
            $this->assertSame($expectedChosenAt, $row->visibility_set_by_admin_at);
        } finally {
            DB::statement(sprintf('DROP TEMPORARY TABLE %s', $tempTable));
        }
    }

    /**
     * @return array<string, array{string|null, bool, string}>
     */
    public static function preserveChoices_givenChoiceInFileAndLive_keepsTheLatest_dataProvider(): array
    {
        return [
            'later choice in the file'   => ['2026-12-26 12:00:00', true, '2026-12-26 12:00:00'],
            'earlier choice in the file' => ['2026-12-24 12:00:00', false, self::LIVE_CHOSEN_AT],
            'no choice in the file'      => [null, false, self::LIVE_CHOSEN_AT],
        ];
    }
}
