<?php

namespace App\Service\Database\Dtos;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class OrphanAuditResult implements Arrayable
{
    public const string STATUS_OK              = 'ok';
    public const string STATUS_TIMEOUT         = 'timeout';
    public const string STATUS_ERROR           = 'error';
    public const string STATUS_SCHEMA_MISMATCH = 'schema_mismatch';
    public const string STATUS_SKIPPED         = 'skipped';

    /**
     * @param array<int, array{value: string, orphans: int}> $topOrphanValues the most common dangling values, most frequent first
     */
    public function __construct(
        public OrphanAuditRelation $relation,
        public string              $status,
        public ?int                $orphanCount,
        public array               $topOrphanValues,
        public ?int                $estimatedRows,
        public int                 $durationMs,
        public ?string             $message = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'relation'          => $this->relation->toArray(),
            'status'            => $this->status,
            'orphan_count'      => $this->orphanCount,
            'top_orphan_values' => $this->topOrphanValues,
            'estimated_rows'    => $this->estimatedRows,
            'duration_ms'       => $this->durationMs,
            'message'           => $this->message,
        ];
    }
}
