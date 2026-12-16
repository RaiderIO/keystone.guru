<?php

namespace App\Console\Commands\Npc;

use App\Service\Npc\Dtos\NpcSpellVisibilityChange;
use App\Service\Npc\NpcSpellVisibilityServiceInterface;
use Illuminate\Console\Command;

class HideDuplicateSpells extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'npc:hideduplicatespells
        {--npc=* : Only these NPC ids}
        {--dry-run : Print what would change without writing it}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Per NPC, keeps only the most informative of its same-name spells visible and hides the rest for that NPC only.';

    public function handle(NpcSpellVisibilityServiceInterface $npcSpellVisibilityService): int
    {
        $npcIds = array_map(intval(...), (array)$this->option('npc'));
        $dryRun = (bool)$this->option('dry-run');

        $changes = $npcSpellVisibilityService->hideDuplicateSpells(array_values($npcIds), $dryRun);

        $changes->each(function (NpcSpellVisibilityChange $change) use ($dryRun): void {
            $this->line(sprintf(
                '%snpc %d spell %d (%s): %s, keeping spell %d',
                $dryRun ? '[dry-run] ' : '',
                $change->npcId,
                $change->spellId,
                $change->spellName,
                $change->hiddenForNpc ? 'hide' : 'show',
                $change->keptSpellId,
            ));
        });

        $this->info(sprintf(
            '%s%d NPCs affected, %d rows hidden, %d rows shown again',
            $dryRun ? 'Dry run: ' : '',
            $changes->pluck('npcId')->unique()->count(),
            $changes->where('hiddenForNpc', true)->count(),
            $changes->where('hiddenForNpc', false)->count(),
        ));

        return self::SUCCESS;
    }
}
