<?php

namespace App\Service\CombatLog\FactSet;

/**
 * The `ingest` binary is missing or not executable. That holds for every file a process extracts, so only the first
 * one is reported.
 */
class FactSetBinaryMissingException extends FactSetProcessException
{
    public function __construct(
        string               $message,
        public readonly bool $alreadyReported,
    ) {
        parent::__construct($message);
    }
}
