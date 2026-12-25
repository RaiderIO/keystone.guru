<?php

namespace App\Console\Commands\Npc;

use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use App\Service\Spell\DuplicateSpellServiceInterface;
use Illuminate\Console\Command;

class HideDuplicateSpells extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'npc:hideduplicatespells {--dry-run : Only list what would be hidden and what is left to choose}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Hides, for every NPC, the same-name spells another spell makes redundant, and lists the ones an admin has to choose between.';

    public function handle(DuplicateSpellServiceInterface $duplicateSpellService): int
    {
        $isDryRun = (bool)$this->option('dry-run');
        $groups   = $duplicateSpellService->getGroups();
        if ($groups->isEmpty()) {
            $this->info('No NPC has two visible spells with the same name. This needs npc_spells, which only combat logs fill.');

            return self::SUCCESS;
        }

        $toHide = $groups->sum(static fn(DuplicateSpellGroup $group): int => count($group->keptIdByHiddenId));
        foreach ($groups as $group) {
            foreach ($group->keptIdByHiddenId as $hiddenId => $keptId) {
                $this->line(sprintf('hide %d, keep %d (%s)', $hiddenId, $keptId, $group->name));
            }
        }

        $candidates = $groups->filter(static fn(DuplicateSpellGroup $group): bool => $group->isCandidate());
        foreach ($candidates as $group) {
            $this->line(sprintf('choose between %s (%s)', $group->undecidedSpells->keys()->implode(', '), $group->name));
        }

        if ($isDryRun) {
            $this->info(sprintf('%d same-name groups, %d spells would be hidden.', $groups->count(), $toHide));
        } else {
            $this->info(sprintf('%d same-name groups, %d spells hidden.', $groups->count(), $duplicateSpellService->hideDuplicates($groups)));
            $this->comment('Run mapping:save and commit spells.json: a seed without it shows these spells again.');
        }

        if ($candidates->isNotEmpty()) {
            $this->warn(sprintf(
                'REMIND THE OWNER: %d groups wait for a choice on %s',
                $candidates->count(),
                route('admin.tools.npc.duplicatespells'),
            ));
        }

        return self::SUCCESS;
    }
}
