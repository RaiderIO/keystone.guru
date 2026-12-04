<?php

namespace App\Service\Database;

use App\Service\Database\Dtos\OrphanAuditRelation;
use App\Service\Database\Dtos\OrphanAuditResult;
use Illuminate\Support\Collection;

interface OrphanAuditServiceInterface
{
    /**
     * Every belongsTo / belongsToMany reference declared on a model under app/Models, one entry per distinct column.
     *
     * @return Collection<string, OrphanAuditRelation> keyed by OrphanAuditRelation::getKey(), sorted by key
     */
    public function discoverRelations(bool $includeCombatLog): Collection;

    public function auditRelation(OrphanAuditRelation $relation, int $timeoutSeconds): OrphanAuditResult;

    /**
     * The read-only query counting the dangling rows of one relation, or null when it cannot be expressed as a
     * single query (polymorphic, or the two tables live on different database servers).
     */
    public function buildOrphanCountSql(OrphanAuditRelation $relation, ?int $timeoutSeconds = null): ?string;

    /**
     * All relations' orphan counts as one UNION ALL statement, one row per relation.
     *
     * @param Collection<string, OrphanAuditRelation> $relations
     */
    public function buildAuditSql(Collection $relations): string;
}
