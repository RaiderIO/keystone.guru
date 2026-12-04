<?php

namespace App\Service\Database\Dtos;

use Illuminate\Contracts\Support\Arrayable;

/**
 * One column that refers to a row in another table: `childTable.childKey` points at `parentTable.parentKey`.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class OrphanAuditRelation implements Arrayable
{
    public const string KIND_BELONGS_TO      = 'belongs_to';
    public const string KIND_BELONGS_TO_MANY = 'belongs_to_many';
    public const string KIND_POLYMORPHIC     = 'polymorphic';

    /**
     * @param list<string> $sources `Model::relation` names that declare this reference
     */
    public function __construct(
        public string $kind,
        public array  $sources,
        public string $childConnection,
        public string $childTable,
        public string $childKey,
        public string $parentConnection,
        public string $parentTable,
        public string $parentKey,
    ) {
    }

    public function getKey(): string
    {
        return sprintf(
            '%s:%s.%s>%s:%s.%s',
            $this->childConnection,
            $this->childTable,
            $this->childKey,
            $this->parentConnection,
            $this->parentTable,
            $this->parentKey,
        );
    }

    public function isAuditable(): bool
    {
        return $this->kind !== self::KIND_POLYMORPHIC;
    }

    public function touchesConnection(string $connection): bool
    {
        return $this->childConnection === $connection || $this->parentConnection === $connection;
    }

    /**
     * @param list<string> $sources
     */
    public function withSources(array $sources): self
    {
        return new self(
            $this->kind,
            $sources,
            $this->childConnection,
            $this->childTable,
            $this->childKey,
            $this->parentConnection,
            $this->parentTable,
            $this->parentKey,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key'               => $this->getKey(),
            'kind'              => $this->kind,
            'sources'           => $this->sources,
            'child_connection'  => $this->childConnection,
            'child_table'       => $this->childTable,
            'child_key'         => $this->childKey,
            'parent_connection' => $this->parentConnection,
            'parent_table'      => $this->parentTable,
            'parent_key'        => $this->parentKey,
        ];
    }
}
