<?php

namespace App\Console\Commands\Database;

use App\Service\Database\Dtos\OrphanAuditRelation;
use App\Service\Database\Dtos\OrphanAuditResult;
use App\Service\Database\OrphanAuditServiceInterface;
use Illuminate\Console\Command;

class AuditOrphans extends Command
{
    protected $signature = 'db:auditorphans
        {--sql : Print the whole audit as one read-only UNION ALL statement instead of running it}
        {--include-combatlog : Include relations that touch the combatlog database}
        {--relation=* : Only audit relations whose key contains this text}
        {--timeout=300 : Seconds a single relation may take before it is reported as timed out}';

    protected $description = 'Counts the rows whose belongsTo / belongsToMany column points at a row that does not exist. Run by hand to judge referential damage; the admin panel has the same audit.';

    public function handle(OrphanAuditServiceInterface $orphanAuditService): int
    {
        $filters   = $this->option('relation');
        $relations = $orphanAuditService->discoverRelations((bool)$this->option('include-combatlog'))
            ->filter(static function (OrphanAuditRelation $relation) use ($filters): bool {
                if (empty($filters)) {
                    return true;
                }

                foreach ($filters as $filter) {
                    if ($filter !== null && str_contains($relation->getKey(), $filter)) {
                        return true;
                    }
                }

                return false;
            });

        if ($this->option('sql')) {
            $this->line($orphanAuditService->buildAuditSql($relations));

            return self::SUCCESS;
        }

        $timeout = (int)$this->option('timeout');
        $results = [];
        $this->withProgressBar($relations, static function (OrphanAuditRelation $relation) use ($orphanAuditService, $timeout, &$results): void {
            $results[] = $orphanAuditService->auditRelation($relation, $timeout);
        });
        $this->newLine(2);

        usort($results, static fn(OrphanAuditResult $a, OrphanAuditResult $b): int => [self::getSortRank($a), $b->orphanCount ?? 0, $a->relation->getKey()] <=> [self::getSortRank($b), $a->orphanCount ?? 0, $b->relation->getKey()]);

        $this->table(
            ['Relation', 'Status', 'Orphans', 'Est. rows', 'Top orphan values', 'ms'],
            array_map(static fn(OrphanAuditResult $result): array => [
                $result->relation->getKey(),
                $result->message === null ? $result->status : sprintf('%s: %s', $result->status, $result->message),
                $result->orphanCount ?? '-',
                $result->estimatedRows ?? '-',
                implode(', ', array_map(static fn(array $value): string => sprintf('%s (%d)', $value['value'], $value['orphans']), $result->topOrphanValues)),
                $result->durationMs,
            ], $results),
        );

        return self::SUCCESS;
    }

    /**
     * Orphans first, then relations that failed to count, then clean ones, then skipped ones.
     */
    private static function getSortRank(OrphanAuditResult $result): int
    {
        return match (true) {
            $result->orphanCount > 0                              => 0,
            $result->status === OrphanAuditResult::STATUS_OK      => 2,
            $result->status === OrphanAuditResult::STATUS_SKIPPED => 3,
            default                                               => 1,
        };
    }
}
