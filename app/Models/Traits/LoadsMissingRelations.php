<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Model
 */
trait LoadsMissingRelations
{
    /**
     * Makes sure that reading these relations does not count as lazy loading. A model of a collection that autoloads its
     * relations is left alone: the read then loads the relation for the whole collection, loadMissing() for this model only.
     *
     * @param array<int, string>|string $relations
     */
    public function loadMissingUnlessAutoloaded(array|string $relations): static
    {
        return $this->hasRelationAutoloadCallback() ? $this : $this->loadMissing($relations);
    }
}
