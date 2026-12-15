<?php

namespace App\Service\Spell\Description\Logging;

use App\Logging\EventStructuredLogging;

class SpellDescriptionImportServiceLogging extends EventStructuredLogging implements SpellDescriptionImportServiceLoggingInterface
{
    public function importTranslationsLocaleStart(string $locale): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }
}
