<?php

namespace App\Models\Notification;

use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\User;
use Database\Factories\Notification\UserNotificationPreferenceFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One user's choice for one notification type on one channel.
 *
 * Sparse: a row only exists where the user diverges from {@see NotificationChannel::isEnabledByDefault()},
 * so an account that never touched its preferences has no rows at all.
 *
 * @property int                 $id
 * @property int                 $user_id
 * @property NotificationType    $type
 * @property NotificationChannel $channel
 * @property bool                $enabled
 * @property Carbon|null         $created_at
 * @property Carbon|null         $updated_at
 *
 * @property User $user
 *
 * @mixin Eloquent
 */
class UserNotificationPreference extends Model
{
    /** @use HasFactory<UserNotificationPreferenceFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'type',
        'channel',
        'enabled',
    ];

    protected function casts(): array
    {
        return [
            'type'    => NotificationType::class,
            'channel' => NotificationChannel::class,
            'enabled' => 'bool',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
