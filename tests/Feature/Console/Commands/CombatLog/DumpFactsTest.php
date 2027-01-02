<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The committed facts next to each synthetic fixture are what PHP writes; the Rust crate's own test holds its output
 * to the same files, so together they keep PHP and Rust conformant.
 */
#[Group('CombatLog')]
#[Group('NpcWorth')]
#[Group('WalkGraph')]
#[Group(Tier::FULL)]
final class DumpFactsTest extends PublicTestCase
{
    private const string FIXTURES = 'rust/ingest/tests/fixtures';

    /**
     * @param array<string, string> $runContext
     */
    #[Test]
    #[DataProvider('fixtureProvider')]
    public function handle_givenASyntheticFixture_writesTheCommittedFacts(string $fixture, array $runContext): void
    {
        // Arrange
        $expected = file_get_contents(base_path(sprintf('%s/%s.facts.json', self::FIXTURES, $fixture)));

        // Act
        $exitCode = Artisan::call('combatlog:dumpfacts', [
            'files'       => [base_path(sprintf('%s/%s.txt', self::FIXTURES, $fixture))],
            '--reference' => base_path(sprintf('%s/reference.json', self::FIXTURES)),
            ...$runContext,
        ]);

        // Assert
        $this->assertSame(0, $exitCode);
        $this->assertSame($expected, Artisan::output());
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function fixtureProvider(): array
    {
        return [
            'challenge mode'       => ['npcworth_challenge_mode', []],
            'zone change'          => ['npcworth_zone_change', []],
            'project dungeon'      => ['npcworth_project_dungeon', []],
            'advanced logging off' => ['npcworth_advanced_logging_off', []],
            // The run context the Rust fixtures test passes too
            'run context'                  => ['npcworth_run_context', ['--key-level' => '14', '--affix-ids' => '9,152']],
            'walk graph'                   => ['walkgraph_challenge_mode', []],
            'walk graph infinite position' => ['walkgraph_infinite_position', []],
            'encounter attempts'           => ['encountermechanic_encounter_attempts', []],
            'encounter data float formats' => ['encountermechanic_float_formats', []],
            'npc sightings'                => ['createmissingnpc_sightings', []],
            'npc spells'                   => ['spelldata_npc_spells', []],
            'npc aura sightings'           => ['npccharacteristic_aura_sightings', []],
            'spell counters'               => ['spellcounter_counters', []],
            'immunity bypass windows'      => ['immunitybypass_windows', []],
            'invalid utf-8 lines'          => ['invalid_utf8_lines', []],
            'no version line'              => ['context_no_version_line', []],
            'rio header continues the run' => ['context_rio_header_continues_run', []],
        ];
    }

    #[Test]
    public function handle_givenAChallengeModeTheReferenceDoesNotKnow_writesAnErrorLineAndFails(): void
    {
        // Arrange
        $reference = tempnam(sys_get_temp_dir(), 'reference-');
        $this->assertIsString($reference);
        file_put_contents($reference, '{"blocked_spell_ids":[],"charm_spell_ids":[],"defeated_percentages":{},"dungeon_ids_by_challenge_mode_id":{},"dungeon_ids_by_map_id":{},"encounter_npc_ids":{},"immunity_definitions":[{"blocks_damage":true,"blocks_harmful_auras":true,"buff_spell_ids":[642],"max_duration_ms":8000,"property":"bypass_divine_shield","protected_schools_mask":127}],"project_dungeon_ids_by_challenge_mode_id":{},"project_dungeon_ids_by_map_id":{},"summoned_npc_ids":[],"ui_map_id_mapping":{},"ui_map_ids_by_dungeon_id":{},"walk_graph":{"cell_size":3.0,"max_speed":14.0,"max_step_distance":15.0,"max_step_seconds":2.0}}');

        try {
            // Act
            $exitCode = Artisan::call('combatlog:dumpfacts', [
                'files'       => [base_path(sprintf('%s/npcworth_challenge_mode.txt', self::FIXTURES))],
                '--reference' => $reference,
            ]);

            // Assert
            $this->assertSame(1, $exitCode);
            $this->assertSame("{\"error\":\"Line 4: No dungeon for challenge mode 9001\"}\n", Artisan::output());
        } finally {
            unlink($reference);
        }
    }
}
