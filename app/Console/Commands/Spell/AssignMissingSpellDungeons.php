<?php

namespace App\Console\Commands\Spell;

use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class AssignMissingSpellDungeons extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'spell:assignmissingdungeons {npc? : The NPC ID to assign missing spell dungeons for}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Assigns a dungeon to spells that are missing one but are used by npcs that have a dungeon assigned.';

    /**
     * Execute the console command.
     */
    public function handle(
        NpcRepositoryInterface          $npcRepository,
        SpellDungeonRepositoryInterface $spellDungeonRepository,
    ): int {
        $bar = $this->output->createProgressBar($npcRepository->countAll());
        $bar->start();

        $npcId = $this->argument('npc');

        $npcRepository->chunkWithDungeonsAndSpellDungeons(
            $npcId === null ? null : (int)$npcId,
            100,
            function (Collection $npcs) use ($spellDungeonRepository, $bar): void {
                foreach ($npcs as $npc) {
                    /** @var Npc $npc */
                    // No dungeons assigned, cannot infer anything
                    if ($npc->npcDungeons->count() === 0) {
                        continue;
                    }

                    // For each spell this NPC can cast, ensure that that spell is also assigned to the same dungeon(s)
                    $npc->npcSpells->each(function (NpcSpell $npcSpell) use ($npc, $spellDungeonRepository) {
                        /** @var Spell|null $spell */
                        $spell = $npcSpell->spell;

                        // An NpcSpell can point at a spell the spells table does not have yet: the combat log
                        // pipeline records the (npc, spell) pair the moment it observes the cast, and the
                        // spells row is filled in later by the spell data pipeline. The MDT import used to
                        // create such rows too and no longer does (#3989), but the ones it already created
                        // remain. Nothing can be inferred for either until the spell itself is known.
                        // (a bare return skips this NpcSpell; returning false would stop the whole each())
                        if ($spell === null) {
                            return;
                        }

                        // For each dungeon this NPC is in, ensure the spell is also assigned to that dungeon
                        foreach ($npc->npcDungeons as $npcDungeon) {
                            if ($spell->spellDungeons->pluck('dungeon_id')->contains($npcDungeon->dungeon_id)) {
                                continue;
                            }

                            $spellDungeonRepository->firstOrCreateLink($spell->id, $npcDungeon->dungeon_id);
                        }
                    });
                }

                $bar->advance($npcs->count());
            },
        );

        $bar->finish();
        $this->newLine();

        return 0;
    }
}
