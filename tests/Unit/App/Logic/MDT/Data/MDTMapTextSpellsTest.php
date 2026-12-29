<?php

namespace Tests\Unit\App\Logic\MDT\Data;

use App\Logic\MDT\Data\MDTMapTextSpells;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('MDT')]
final class MDTMapTextSpellsTest extends TestCase
{
    #[Test]
    public function all_givenThePickerOfMDT_returnsItsSpells(): void
    {
        // Arrange
        $lua = (string)file_get_contents(dirname(__DIR__, 6) . '/vendor/nnoggie/mythicdungeontools/Modules/PresetTextSpells.lua');
        preg_match_all('/\{ id = (\d+), name = "([^"]+)", class = "([A-Z]+)", category = "([a-z]+)" }/', $lua, $matches, PREG_SET_ORDER);

        $expected = [];
        foreach ($matches as [, $spellId, $name, $class, $category]) {
            $expected[$category][(int)$spellId] = [$name, $class];
        }

        // Act
        $spells = array_map(
            static fn(array $spells): array => array_map(
                static fn(array $spell): array => [$spell[0], $spell[1] === null ? 'GENERAL' : strtoupper(str_replace('_', '', $spell[1]))],
                $spells,
            ),
            MDTMapTextSpells::ALL,
        );

        // Assert
        $this->assertNotEmpty($expected);
        $this->assertSame(substr_count($lua, 'category = "'), array_sum(array_map(count(...), $expected)));
        $this->assertSame($expected, $spells);
    }
}
