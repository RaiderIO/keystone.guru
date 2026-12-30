<?php

namespace App\Console\Commands\Localization\Npc;

use App\Console\Commands\Localization\Traits\ExportsTranslations;
use App\Models\Npc\Npc;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ExportNpcNames extends Command
{
    use ExportsTranslations;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'localization:exportnpcnames';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = "Exports all current NPC names and saves them to the en_US/npcs.php file.";

    public function handle(NpcRepositoryInterface $npcRepository): int
    {
        // Start off with the existing array
        $export = __('npcs', [], 'en_US');
        if (!is_array($export)) {
            $export = [];
        }

        $npcRepository->chunkAll(1000, function (Collection $npcs) use (&$export): void {
            /** @var Collection<int, Npc> $npcs */
            foreach ($npcs as $npc) {
                if (empty($npc->name) || Str::startsWith($npc->name, ['npcs.'])) {
                    continue;
                }

                $export[$npc->id] = $npc->name;
            }
        });

        ksort($export);

        return $this->exportTranslations('en_US', 'npcs.php', $export) ? 0 : 1;
    }
}
