<?php

namespace App\Models\Creator;

use App\Models\User;
use Database\Factories\Creator\CreatorFollowFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A user following a creator, so the creator's publicly listed route changes reach them as notifications.
 *
 * @property int         $id
 * @property int         $user_id
 * @property int         $creator_user_id
 * @property Carbon|null $created_at
 *
 * @property User $user
 * @property User $creator
 *
 * @mixin Eloquent
 */
class CreatorFollow extends Model
{
    /** @use HasFactory<CreatorFollowFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'creator_user_id',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_user_id');
    }
}
