<?php

namespace App\Models\Notification;

use Database\Factories\Notification\NotificationScanStateFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * How far a scheduled notification scan has read through a table, so a scan never announces a row
 * twice. Kept in the database rather than the cache: a cache flush must not re-announce history.
 *
 * @property int         $id
 * @property string      $key             The scan this row belongs to.
 * @property int|null    $last_seen_id    The highest id that was processed; null until the scan first ran.
 * @property int|null    $observed_max_id The highest id seen by the last scan that has not been processed yet.
 * @property Carbon|null $observed_at     When observed_max_id was first seen at its current value.
 * @property Carbon|null $last_run_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @mixin Eloquent
 */
class NotificationScanState extends Model
{
    /** @use HasFactory<NotificationScanStateFactory> */
    use HasFactory;

    protected $fillable = [
        'key',
        'last_seen_id',
        'observed_max_id',
        'observed_at',
        'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_id'    => 'integer',
            'observed_max_id' => 'integer',
            'observed_at'     => 'datetime',
            'last_run_at'     => 'datetime',
        ];
    }
}
