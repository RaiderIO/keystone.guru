<?php

namespace App\Service\CombatLog\FactSet;

use RuntimeException;

/**
 * The `ingest facts` subprocess gave no usable facts: missing binary, failure, timeout or malformed output.
 */
class FactSetProcessException extends RuntimeException
{
}
