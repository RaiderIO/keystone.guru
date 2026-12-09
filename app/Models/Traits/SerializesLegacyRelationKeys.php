<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Serializes the relations listed in the using model's LEGACY_RELATION_KEYS constant (relation method
 * name => key) under that key instead of the snake_cased method name. The front-end, the seeder JSON
 * and cached map context payloads read these keys.
 *
 * @mixin Model
 */
trait SerializesLegacyRelationKeys
{
    /**
     * @return array<string, mixed>
     */
    public function relationsToArray(): array
    {
        $legacyKeys = [];
        foreach (static::LEGACY_RELATION_KEYS as $relation => $legacyKey) {
            $legacyKeys[static::$snakeAttributes ? Str::snake($relation) : $relation] = $legacyKey;
        }

        $result = [];
        foreach (parent::relationsToArray() as $key => $value) {
            $result[$legacyKeys[$key] ?? $key] = $value;
        }

        return $result;
    }
}
