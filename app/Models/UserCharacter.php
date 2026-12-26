<?php

namespace App\Models;

use Database\Factories\UserCharacterFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Override;

/**
 * A World of Warcraft character on a user's linked Battle.net account. Private to its owner, unless the owner chose to
 * show it publicly.
 *
 * Region, realm and Blizzard's id together identify a character. A refresh upserts on those three without
 * `public_user_id`, so the row and the owner's choice to show it stay. When a public character changes owner, that upsert
 * fails for the whole batch (MySQL error 3819): in the same transaction, first clear `public_user_id` on the incoming
 * characters that belong to someone else.
 *
 * @property int         $id
 * @property int         $user_id
 * @property int         $user_battle_net_account_id
 * @property int         $game_server_region_id
 * @property int         $blizzard_character_id      Blizzard's character id, only unique within a realm
 * @property string      $realm_slug
 * @property string      $realm_name
 * @property string      $name
 * @property int         $character_class_id
 * @property int         $character_race_id
 * @property int         $faction_id
 * @property int         $level
 * @property int|null    $public_user_id             The owner's id when they show this character publicly, null when it is
 *                                                   private. Unique, so a user shows at most one. The database rejects any
 *                                                   id but the owner's.
 * @property Carbon      $synced_at
 * @property Carbon|null $best_runs_checked_at       When Raider.IO last answered for this character, also when it has no
 *                                                   runs. Null until it did for every season of the expansion.
 * @property float|null  $mythic_plus_score          On Raider.IO in the current season, null when it has none
 * @property string|null $mythic_plus_score_color    The color Raider.IO shows that score in, as #rrggbb
 *
 * @property User                 $user
 * @property UserBattleNetAccount $userBattleNetAccount
 * @property GameServerRegion     $gameServerRegion
 * @property CharacterClass       $characterClass
 * @property CharacterRace        $characterRace
 * @property Faction              $faction
 *
 * @property EloquentCollection<int, UserCharacterBestRun> $bestRuns
 *
 * @mixin Eloquent
 */
class UserCharacter extends Model
{
    /** @use HasFactory<UserCharacterFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'user_battle_net_account_id',
        'game_server_region_id',
        'blizzard_character_id',
        'realm_slug',
        'realm_name',
        'name',
        'character_class_id',
        'character_race_id',
        'faction_id',
        'level',
        'public_user_id',
        'synced_at',
        'best_runs_checked_at',
        'mythic_plus_score',
        'mythic_plus_score_color',
    ];

    protected $hidden = [
        'blizzard_character_id',
        'public_user_id',
    ];

    protected function casts(): array
    {
        return [
            'user_id'                    => 'integer',
            'user_battle_net_account_id' => 'integer',
            'game_server_region_id'      => 'integer',
            'blizzard_character_id'      => 'integer',
            'character_class_id'         => 'integer',
            'character_race_id'          => 'integer',
            'faction_id'                 => 'integer',
            'level'                      => 'integer',
            'public_user_id'             => 'integer',
            'synced_at'                  => 'datetime',
            'best_runs_checked_at'       => 'datetime',
            'mythic_plus_score'          => 'float',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<UserBattleNetAccount, $this> */
    public function userBattleNetAccount(): BelongsTo
    {
        return $this->belongsTo(UserBattleNetAccount::class);
    }

    /** @return BelongsTo<GameServerRegion, $this> */
    public function gameServerRegion(): BelongsTo
    {
        return $this->belongsTo(GameServerRegion::class);
    }

    /** @return BelongsTo<CharacterClass, $this> */
    public function characterClass(): BelongsTo
    {
        return $this->belongsTo(CharacterClass::class);
    }

    /** @return BelongsTo<CharacterRace, $this> */
    public function characterRace(): BelongsTo
    {
        return $this->belongsTo(CharacterRace::class);
    }

    /** @return BelongsTo<Faction, $this> */
    public function faction(): BelongsTo
    {
        return $this->belongsTo(Faction::class);
    }

    /** @return HasMany<UserCharacterBestRun, $this> */
    public function bestRuns(): HasMany
    {
        return $this->hasMany(UserCharacterBestRun::class);
    }

    public function getRaiderIOProfileUrl(): string
    {
        return sprintf(
            'https://raiderio.com/characters/%s/%s/%s',
            rawurlencode((string)array_search($this->game_server_region_id, GameServerRegion::ALL, true)),
            rawurlencode($this->realm_slug),
            rawurlencode($this->name),
        );
    }

    /**
     * The characters these users show publicly, at most one per user. Everything a visitor gets to see of somebody's
     * characters starts here; a hidden character must not even change a yes or no.
     *
     * @param  Builder<self>        $query
     * @param  Collection<int, int> $userIds
     * @return Builder<self>
     */
    #[Scope]
    protected function shownPubliclyBy(Builder $query, Collection $userIds): Builder
    {
        return $query->whereIn('user_characters.public_user_id', $userIds);
    }

    #[Override]
    protected static function boot(): void
    {
        parent::boot();

        // Load the character with lockForUpdate(), in the transaction that deletes it: a refresh at the same moment would
        // otherwise store runs between this and the character's own delete
        static::deleting(static function (UserCharacter $userCharacter): void {
            $userCharacter->bestRuns()->delete();
        });
    }
}
