<?php

namespace App\Service\RaiderIO\Enums;

use App\Service\JsonSchema\JsonSchemaValidator;

/**
 * The JSON Schemas of what Raider.IO answers, written by us for the fields we use only. A field that may be missing or
 * null is so in the schema, and a field we do not know is allowed.
 */
enum RaiderIOResponseSchema: string
{
    case CharacterProfile       = 'character-profile';
    case CharacterProfileRun    = 'character-profile-run';
    case CharacterProfileScores = 'character-profile-scores';
    case CombatLogSegments      = 'combat-log-segments';
    case Error                  = 'error';
    case HeatmapGrid            = 'heatmap-grid';
    case SearchAdvanced         = 'search-advanced';

    /**
     * {@see JsonSchemaValidator::findMismatch()}
     */
    public function findMismatch(mixed $data, string $dataPath = ''): ?string
    {
        return JsonSchemaValidator::findMismatch($data, sprintf('%s/Schemas/%s.schema.json', dirname(__DIR__), $this->value), $dataPath);
    }
}
