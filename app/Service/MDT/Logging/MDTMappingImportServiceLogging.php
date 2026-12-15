<?php

namespace App\Service\MDT\Logging;

use App\Logging\EventStructuredLogging;

class MDTMappingImportServiceLogging extends EventStructuredLogging implements MDTMappingImportServiceLoggingInterface
{
    public function importMapPOIsCreatedNewDungeonStart(int $dungeonStartId, int $floorId): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }
}
