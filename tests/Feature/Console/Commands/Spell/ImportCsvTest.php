<?php

namespace Tests\Feature\Console\Commands\Spell;

use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellCooldownGroup;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('Spell')]
final class ImportCsvTest extends PublicTestCase
{
    private const string CSV_RELATIVE_PATH = 'storage/framework/testing/spell-import-csv-test.csv';
    private const int    EXISTING_SPELL_ID = 961440001;
    private const int    NEW_SPELL_ID      = 961440002;
    private const int    UNLISTED_SPELL_ID = 961440003;

    #[Test]
    public function handle_givenCsvWithExistingAndNewSpell_returnsSuccessAfterUpdatingAndInserting(): void
    {
        // Arrange
        $this->createSpell(self::EXISTING_SPELL_ID, 'Old name');
        $this->createSpell(self::UNLISTED_SPELL_ID, 'Unlisted name');

        try {
            $this->writeCsv([
                [self::EXISTING_SPELL_ID, 'All', 'icon_existing', 'Renamed spell', 'General', 'TRUE'],
                [self::NEW_SPELL_ID, 'All', 'icon_new', 'New spell', 'General', 'FALSE'],
                [self::NEW_SPELL_ID, 'All', 'icon_duplicate', 'Duplicate row', 'General', 'TRUE'],
            ]);

            // Act
            $this->artisan('spell:importcsv', ['relativePath' => self::CSV_RELATIVE_PATH])
                ->assertExitCode(0);

            // Assert
            $existingSpell = Spell::query()->findOrFail(self::EXISTING_SPELL_ID);
            $this->assertSame('Renamed spell', $existingSpell->name);
            $this->assertSame('icon_existing', $existingSpell->icon_name);
            $this->assertTrue($existingSpell->selectable);
            $this->assertSame(SpellCategory::General->translationKey(), $existingSpell->category);
            $this->assertSame(SpellCooldownGroup::All->translationKey(), $existingSpell->cooldown_group);

            $newSpell = Spell::query()->find(self::NEW_SPELL_ID);
            $this->assertNotNull($newSpell);
            $this->assertSame('New spell', $newSpell->name);
            $this->assertSame('icon_new', $newSpell->icon_name);
            $this->assertFalse($newSpell->selectable);

            $this->assertSame('Unlisted name', Spell::query()->findOrFail(self::UNLISTED_SPELL_ID)->name);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenMissingFile_returnsErrorWithoutTouchingSpells(): void
    {
        // Arrange
        $this->createSpell(self::EXISTING_SPELL_ID, 'Old name');

        try {
            // Act
            $this->artisan('spell:importcsv', ['relativePath' => self::CSV_RELATIVE_PATH])
                ->expectsOutput(sprintf('Unable to find file %s', base_path(self::CSV_RELATIVE_PATH)))
                ->assertExitCode(-1);

            // Assert
            $this->assertSame('Old name', Spell::query()->findOrFail(self::EXISTING_SPELL_ID)->name);
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * @param array<int, array<int, int|string>> $rows
     */
    private function writeCsv(array $rows): void
    {
        $lines = ['Class Spell ID,Cooldown Group,Class Icon Name,Class Spell,Class,Active (True/False)'];
        foreach ($rows as $row) {
            $lines[] = implode(',', $row);
        }

        file_put_contents(base_path(self::CSV_RELATIVE_PATH), implode(PHP_EOL, $lines) . PHP_EOL);
    }

    private function createSpell(int $id, string $name): void
    {
        Spell::create([
            'id'              => $id,
            'game_version_id' => 1,
            'dispel_type'     => 'spelldispeltype.none',
            'icon_name'       => 'inv_misc_questionmark',
            'name'            => $name,
            'schools_mask'    => 1,
            'selectable'      => false,
        ]);
    }

    private function cleanUp(): void
    {
        if (file_exists(base_path(self::CSV_RELATIVE_PATH))) {
            unlink(base_path(self::CSV_RELATIVE_PATH));
        }

        Spell::query()->whereKey([self::EXISTING_SPELL_ID, self::NEW_SPELL_ID, self::UNLISTED_SPELL_ID])->delete();
    }
}
