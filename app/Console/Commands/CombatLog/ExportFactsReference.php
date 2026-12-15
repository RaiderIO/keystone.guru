<?php

namespace App\Console\Commands\CombatLog;

use App\Service\CombatLog\NpcWorthFacts\NpcWorthFactsReferenceFactory;
use Illuminate\Console\Command;

class ExportFactsReference extends Command
{
    protected $signature = 'combatlog:exportfactsreference {path : Where to write the reference data JSON}';

    protected $description = 'Writes the reference data the facts extraction reads (dungeons, encounter NPCs, spell lists) for the Rust ingest facts subprocess.';

    public function handle(NpcWorthFactsReferenceFactory $referenceFactory): int
    {
        file_put_contents($this->argument('path'), $referenceFactory->create()->toJson());

        return self::SUCCESS;
    }
}
