<?php

namespace App\Models\Queue;

use Database\Factories\Queue\FailedJobFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Override;

/**
 * A queued job that exhausted its attempts, as written by Laravel's `database-uuids` failed job provider
 * (`config/queue.php` `failed`). Read-only from the application's side: the framework writes these rows.
 *
 * @property int         $id
 * @property string|null $uuid
 * @property string      $connection
 * @property string      $queue
 * @property string      $payload    The serialized job; it can carry user data
 * @property string      $exception  The full exception with its stack trace
 * @property Carbon      $failed_at
 *
 * @mixin Eloquent
 */
class FailedJob extends Model
{
    /** @use HasFactory<FailedJobFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'uuid',
        'connection',
        'queue',
        'payload',
        'exception',
        'failed_at',
    ];

    protected $hidden = [
        'payload',
        'exception',
    ];

    #[Override]
    public function getTable(): string
    {
        return (string)config('queue.failed.table');
    }

    protected function casts(): array
    {
        return [
            'failed_at' => 'datetime',
        ];
    }
}
