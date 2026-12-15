<?php

namespace App\Service\CombatLog\FactSet;

/**
 * A JSON Schema the FactSet or the reference is validated against cannot be loaded. That holds for every file a process
 * extracts, so only the first one is reported.
 */
class FactSetSchemaUnavailableException extends FactSetProcessException
{
    public function __construct(
        string               $message,
        public readonly bool $alreadyReported,
    ) {
        parent::__construct($message);
    }
}
