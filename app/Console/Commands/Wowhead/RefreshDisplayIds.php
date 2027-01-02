<?php

namespace App\Console\Commands\Wowhead;

use App\Models\Dungeon;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Service\Wowhead\WowheadServiceInterface;
use Illuminate\Console\Command;

class RefreshDisplayIds extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'wowhead:refreshdisplayids';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Updates the display ID of all NPCs that do not have them yet.';

    /**
     * Execute the console command.
     */
    public function handle(
        WowheadServiceInterface $wowheadService,
        NpcRepositoryInterface  $npcRepository,
    ): void {
        $npcsToRefresh = $npcRepository->getWithoutDisplayId();

        $this->info(sprintf('Refreshing display_ids for %d npcs..', $npcsToRefresh->count()));

        foreach ($npcsToRefresh as $npc) {
            /** @var Dungeon $dungeon */
            foreach ($npc->dungeons as $dungeon) {
                foreach ($dungeon->getMappingVersionGameVersions() as $gameVersion) {
                    $displayId = $wowheadService->getNpcDisplayId($gameVersion, $npc);

                    // Sleep half a second, don't DDOS wowhead
                    usleep(500000);

                    if ($displayId !== null && $npc->update(['display_id' => $displayId])) {
                        $this->info(sprintf('- %s (%d): %d', __($npc->name), $npc->id, $displayId));
                        break 2;
                    } else {
                        $this->error(sprintf('- Failed to update %s (%d): %d', __($npc->name), $npc->id, $displayId));
                    }
                }
            }
        }
    }
}
