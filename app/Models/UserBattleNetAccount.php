<?php

namespace App\Models;

use Database\Factories\UserBattleNetAccountFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Override;

/**
 * The Battle.net account a user linked to read their characters from. Separate from logging in with Battle.net, which
 * only fills the user's `oauth_id`. The access token of the link is never stored.
 *
 * Never upsert this table: MySQL matches a row on either unique key, so it could overwrite the wrong one. Update the row
 * when a user links the same account again, as deleting it deletes their characters and the choice to show one. Delete
 * any other row in the way through the model before inserting.
 *
 * @property int         $id
 * @property int         $user_id
 * @property int         $battle_net_account_id Blizzard's account id
 * @property string      $battletag
 * @property int         $game_server_region_id The region the user linked through; their characters can be in any region
 * @property string      $scope                 The scopes Blizzard granted
 * @property Carbon      $linked_at
 * @property Carbon|null $characters_synced_at
 *
 * @property User             $user
 * @property GameServerRegion $gameServerRegion
 *
 * @property EloquentCollection<int, UserCharacter> $characters
 *
 * @mixin Eloquent
 */
class UserBattleNetAccount extends Model
{
    /** @use HasFactory<UserBattleNetAccountFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'battle_net_account_id',
        'battletag',
        'game_server_region_id',
        'scope',
        'linked_at',
        'characters_synced_at',
    ];

    protected $hidden = [
        'battle_net_account_id',
        'battletag',
        'scope',
    ];

    protected function casts(): array
    {
        return [
            'user_id'               => 'integer',
            'battle_net_account_id' => 'integer',
            'game_server_region_id' => 'integer',
            'linked_at'             => 'datetime',
            'characters_synced_at'  => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<GameServerRegion, $this> */
    public function gameServerRegion(): BelongsTo
    {
        return $this->belongsTo(GameServerRegion::class);
    }

    /** @return HasMany<UserCharacter, $this> */
    public function characters(): HasMany
    {
        return $this->hasMany(UserCharacter::class);
    }

    #[Override]
    protected static function boot(): void
    {
        parent::boot();

        static::deleting(static function (UserBattleNetAccount $userBattleNetAccount): void {
            DB::transaction(static function () use ($userBattleNetAccount): void {
                // Deleted per-model: UserCharacter::deleting removes the best runs and scores
                foreach ($userBattleNetAccount->characters()->lockForUpdate()->get() as $userCharacter) {
                    $userCharacter->delete();
                }
            }, 3);
        });
    }
}
