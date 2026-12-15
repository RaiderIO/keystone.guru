<?php

namespace App\Service\CombatLog\NpcWorthFacts;

use RuntimeException;

/**
 * The `ingest facts` subprocess gave no usable facts: missing binary, failure, timeout or malformed output.
 */
class NpcWorthFactsProcessException extends RuntimeException
{
}
