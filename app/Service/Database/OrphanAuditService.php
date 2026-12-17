<?php

namespace App\Service\Database;

use App\Service\Database\Dtos\OrphanAuditRelation;
use App\Service\Database\Dtos\OrphanAuditResult;
use App\Service\Database\Logging\OrphanAuditServiceLoggingInterface;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

class OrphanAuditService implements OrphanAuditServiceInterface
{
    public const string COMBAT_LOG_CONNECTION = 'combatlog';

    private const int TOP_ORPHAN_VALUES_LIMIT = 5;

    /** MySQL ER_QUERY_TIMEOUT: the MAX_EXECUTION_TIME hint interrupted the statement. */
    private const int MYSQL_ERROR_QUERY_TIMEOUT = 3024;

    /** Base table or view not found, column not found: the relation names a table or column the schema lacks. */
    private const array SQLSTATES_SCHEMA_MISMATCH = ['42S02', '42S22'];

    public function __construct(
        private readonly OrphanAuditServiceLoggingInterface $log,
    ) {
    }

    public function discoverRelations(bool $includeCombatLog): Collection
    {
        /** @var array<string, OrphanAuditRelation> $relations */
        $relations = [];

        foreach ($this->getModelClasses() as $modelClass) {
            foreach ($this->getRelationsOfModel($modelClass) as $relation) {
                $key = $relation->getKey();
                if (isset($relations[$key])) {
                    $relations[$key] = $relations[$key]->withSources(
                        array_values(array_unique([...$relations[$key]->sources, ...$relation->sources])),
                    );
                } else {
                    $relations[$key] = $relation;
                }
            }
        }

        ksort($relations);

        return collect($relations)
            ->filter(static fn(OrphanAuditRelation $relation): bool => $includeCombatLog || !$relation->touchesConnection(self::COMBAT_LOG_CONNECTION));
    }

    public function auditRelation(OrphanAuditRelation $relation, int $timeoutSeconds): OrphanAuditResult
    {
        $start = hrtime(true);

        try {
            $this->log->auditRelationStart(relationKey: $relation->getKey(), timeoutSeconds: $timeoutSeconds);

            if (!$this->canJoin($relation)) {
                $result = $this->createResult(
                    $relation,
                    OrphanAuditResult::STATUS_SKIPPED,
                    $start,
                    message: $relation->isAuditable() ? 'The tables live on different database servers' : 'Polymorphic relation',
                );
            } else {
                $connection    = DB::connection($relation->childConnection);
                $estimatedRows = $this->getEstimatedRows($connection, $relation->childTable);

                try {
                    [$orphanCount, $topOrphanValues] = $this->countOrphans($relation, $timeoutSeconds);

                    $result = $this->createResult(
                        $relation,
                        OrphanAuditResult::STATUS_OK,
                        $start,
                        $orphanCount,
                        $topOrphanValues,
                        $estimatedRows,
                    );
                } catch (QueryException $ex) {
                    if ((int)($ex->errorInfo[1] ?? 0) === self::MYSQL_ERROR_QUERY_TIMEOUT) {
                        $this->log->auditRelationTimedOut(relationKey: $relation->getKey());

                        $result = $this->createResult(
                            $relation,
                            OrphanAuditResult::STATUS_TIMEOUT,
                            $start,
                            estimatedRows: $estimatedRows,
                            message: sprintf('Exceeded %d seconds', $timeoutSeconds),
                        );
                    } else {
                        $message = $ex->getPrevious()?->getMessage() ?? $ex->getMessage();
                        $this->log->auditRelationFailed(relationKey: $relation->getKey(), message: $message);

                        $result = $this->createResult(
                            $relation,
                            in_array($ex->errorInfo[0] ?? null, self::SQLSTATES_SCHEMA_MISMATCH, true) ?
                                OrphanAuditResult::STATUS_SCHEMA_MISMATCH : OrphanAuditResult::STATUS_ERROR,
                            $start,
                            estimatedRows: $estimatedRows,
                            message: $message,
                        );
                    }
                }
            }
        } finally {
            $this->log->auditRelationEnd(
                status: isset($result) ? $result->status : OrphanAuditResult::STATUS_ERROR,
                orphanCount: isset($result) ? $result->orphanCount : null,
                durationMs: $this->elapsedMs($start),
            );
        }

        return $result;
    }

    public function buildOrphanCountSql(OrphanAuditRelation $relation, ?int $timeoutSeconds = null): ?string
    {
        if (!$this->canJoin($relation)) {
            return null;
        }

        return sprintf(
            'SELECT %sCOUNT(*) AS orphans %s',
            $this->buildTimeoutHint($timeoutSeconds),
            $this->buildOrphanFromClause($relation),
        );
    }

    public function buildAuditSql(Collection $relations): string
    {
        $selects    = [];
        $unjoinable = [];

        foreach ($relations as $relation) {
            if (!$this->canJoin($relation)) {
                $unjoinable[] = sprintf('-- skipped: %s (%s)', $relation->getKey(), $relation->kind);

                continue;
            }

            $selects[] = sprintf(
                'SELECT %s AS relation_key, COUNT(*) AS orphans %s',
                $this->quoteString($relation->getKey()),
                $this->buildOrphanFromClause($relation),
            );
        }

        return implode(PHP_EOL, [
            ...$unjoinable,
            sprintf('%s;', implode(sprintf('%sUNION ALL%s', PHP_EOL, PHP_EOL), $selects)),
        ]);
    }

    /**
     * One statement, so one MAX_EXECUTION_TIME covers the whole relation: the window total is computed over every
     * dangling value before LIMIT keeps the most common ones.
     *
     * @return array{int, array<int, array{value: string, orphans: int}>}
     */
    private function countOrphans(OrphanAuditRelation $relation, int $timeoutSeconds): array
    {
        $connection = DB::connection($relation->childConnection);
        $grammar    = $connection->getQueryGrammar();

        $rows = $connection->select(sprintf(
            'SELECT %s%s AS value, COUNT(*) AS orphans, SUM(COUNT(*)) OVER () AS total %s GROUP BY %s ORDER BY orphans DESC LIMIT %d',
            $this->buildTimeoutHint($timeoutSeconds),
            $grammar->wrap(sprintf('c.%s', $relation->childKey)),
            $this->buildOrphanFromClause($relation),
            $grammar->wrap(sprintf('c.%s', $relation->childKey)),
            self::TOP_ORPHAN_VALUES_LIMIT,
        ));

        return [
            empty($rows) ? 0 : (int)data_get($rows[0], 'total'),
            array_map(static fn(object $row): array => [
                'value'   => (string)data_get($row, 'value'),
                'orphans' => (int)data_get($row, 'orphans'),
            ], $rows),
        ];
    }

    private function buildOrphanFromClause(OrphanAuditRelation $relation): string
    {
        $grammar = DB::connection($relation->childConnection)->getQueryGrammar();

        $childColumn  = $grammar->wrap(sprintf('c.%s', $relation->childKey));
        $parentColumn = $grammar->wrap(sprintf('p.%s', $relation->parentKey));

        return sprintf(
            'FROM %s AS c LEFT JOIN %s AS p ON %s = %s WHERE %s IS NOT NULL AND %s IS NULL',
            $this->qualifiedTable($relation->childConnection, $relation->childTable),
            $this->qualifiedTable($relation->parentConnection, $relation->parentTable),
            $parentColumn,
            $childColumn,
            $childColumn,
            $parentColumn,
        );
    }

    private function buildTimeoutHint(?int $timeoutSeconds): string
    {
        return $timeoutSeconds === null ? '' : sprintf('/*+ MAX_EXECUTION_TIME(%d) */ ', $timeoutSeconds * 1000);
    }

    private function qualifiedTable(string $connectionName, string $table): string
    {
        // Not wrapTable(): it splits on every dot, and database names such as `keystone.guru.dev_2` contain dots
        return sprintf(
            '%s.%s',
            $this->quoteIdentifier(DB::connection($connectionName)->getDatabaseName()),
            $this->quoteIdentifier($table),
        );
    }

    private function quoteIdentifier(string $identifier): string
    {
        return sprintf('`%s`', str_replace('`', '``', $identifier));
    }

    private function canJoin(OrphanAuditRelation $relation): bool
    {
        if (!$relation->isAuditable()) {
            return false;
        }

        if ($relation->childConnection === $relation->parentConnection) {
            return true;
        }

        $child  = DB::connection($relation->childConnection);
        $parent = DB::connection($relation->parentConnection);

        return $child->getConfig('host') === $parent->getConfig('host')
            && (string)$child->getConfig('port') === (string)$parent->getConfig('port');
    }

    private function getEstimatedRows(Connection $connection, string $table): ?int
    {
        $row = $connection->selectOne(
            'SELECT TABLE_ROWS AS estimated_rows FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$connection->getDatabaseName(), $table],
        );

        return $row?->estimated_rows === null ? null : (int)$row->estimated_rows;
    }

    private function quoteString(string $value): string
    {
        return sprintf("'%s'", str_replace(['\\', "'"], ['\\\\', "\\'"], $value));
    }

    /**
     * @param array<int, array{value: string, orphans: int}> $topOrphanValues
     */
    private function createResult(
        OrphanAuditRelation $relation,
        string              $status,
        int                 $start,
        ?int                $orphanCount = null,
        array               $topOrphanValues = [],
        ?int                $estimatedRows = null,
        ?string             $message = null,
    ): OrphanAuditResult {
        return new OrphanAuditResult(
            $relation,
            $status,
            $orphanCount,
            $topOrphanValues,
            $estimatedRows,
            $this->elapsedMs($start),
            $message,
        );
    }

    private function elapsedMs(int $start): int
    {
        return (int)round((hrtime(true) - $start) / 1_000_000);
    }

    /**
     * @return list<class-string<Model>>
     */
    private function getModelClasses(): array
    {
        $result = [];

        foreach (File::allFiles(app_path('Models')) as $file) {
            $class = sprintf(
                'App\\Models\\%s',
                str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname()),
            );

            if (!class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(Model::class)) {
                continue;
            }

            /** @var class-string<Model> $class */
            $result[] = $class;
        }

        sort($result);

        return $result;
    }

    /**
     * @param  class-string<Model>       $modelClass
     * @return list<OrphanAuditRelation>
     */
    private function getRelationsOfModel(string $modelClass): array
    {
        $result = [];

        try {
            /** @var Model $model */
            $model = new $modelClass();
        } catch (Throwable $ex) {
            $this->log->discoverRelationsInvokeFailed(modelClass: $modelClass, method: '__construct', message: $ex->getMessage());

            return [];
        }

        foreach ((new ReflectionClass($modelClass))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
                continue;
            }

            $returnType = $method->getReturnType();
            if (!$returnType instanceof ReflectionNamedType || $returnType->isBuiltin()) {
                continue;
            }

            $returnClass = $returnType->getName();
            if (!is_a($returnClass, BelongsTo::class, true) && !is_a($returnClass, BelongsToMany::class, true)) {
                continue;
            }

            try {
                $relation = $model->{$method->getName()}();
            } catch (Throwable $ex) {
                $this->log->discoverRelationsInvokeFailed(modelClass: $modelClass, method: $method->getName(), message: $ex->getMessage());

                continue;
            }

            $source = sprintf('%s::%s', $modelClass, $method->getName());
            array_push($result, ...$this->createRelations($model, $relation, $source));
        }

        return $result;
    }

    /**
     * @return list<OrphanAuditRelation>
     */
    private function createRelations(Model $model, mixed $relation, string $source): array
    {
        $childConnection = $this->getConnectionNameOf($model);

        if ($relation instanceof MorphTo) {
            return [
                new OrphanAuditRelation(
                    OrphanAuditRelation::KIND_POLYMORPHIC,
                    [$source],
                    $childConnection,
                    $model->getTable(),
                    $relation->getForeignKeyName(),
                    $childConnection,
                    sprintf('<%s>', $relation->getMorphType()),
                    $relation->getOwnerKeyName(),
                ),
            ];
        }

        if ($relation instanceof BelongsTo) {
            $related = $relation->getRelated();

            return [
                new OrphanAuditRelation(
                    OrphanAuditRelation::KIND_BELONGS_TO,
                    [$source],
                    $childConnection,
                    $model->getTable(),
                    $relation->getForeignKeyName(),
                    $this->getConnectionNameOf(new ($related::class)()),
                    $related->getTable(),
                    $relation->getOwnerKeyName(),
                ),
            ];
        }

        if ($relation instanceof BelongsToMany) {
            $related = $relation->getRelated();

            return [
                new OrphanAuditRelation(
                    $relation instanceof MorphToMany ? OrphanAuditRelation::KIND_POLYMORPHIC : OrphanAuditRelation::KIND_BELONGS_TO_MANY,
                    [$source],
                    $childConnection,
                    $relation->getTable(),
                    $relation->getForeignPivotKeyName(),
                    $childConnection,
                    $model->getTable(),
                    $relation->getParentKeyName(),
                ),
                new OrphanAuditRelation(
                    OrphanAuditRelation::KIND_BELONGS_TO_MANY,
                    [$source],
                    $childConnection,
                    $relation->getTable(),
                    $relation->getRelatedPivotKeyName(),
                    $this->getConnectionNameOf(new ($related::class)()),
                    $related->getTable(),
                    $relation->getRelatedKeyName(),
                ),
            ];
        }

        return [];
    }

    private function getConnectionNameOf(Model $model): string
    {
        return $model->getConnectionName() ?? (string)config('database.default');
    }
}
