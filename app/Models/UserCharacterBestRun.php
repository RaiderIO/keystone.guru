<?php

namespace App\Models;

use Database\Factories\UserCharacterBestRunFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The highest key a linked character completed within the time limit, per dungeon and season, as Raider.IO reports it.
 *
 * It has no user id on purpose: whose run it is follows from the character. The runs go when their character is deleted
 * through the model; deleting characters by query fires no model events and leaves their runs behind.
 *
 * @property int    $id
 * @property int    $user_character_id
 * @property int    $season_id
 * @property int    $dungeon_id
 * @property int    $key_level
 * @property Carbon $completed_at
 *
 * @property UserCharacter $userCharacter
 * @property Season        $season
 * @property Dungeon       $dungeon
 *
 * @mixin Eloquent
 */
class UserCharacterBestRun extends Model
{
    /** @use HasFactory<UserCharacterBestRunFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_character_id',
        'season_id',
        'dungeon_id',
        'key_level',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'user_character_id' => 'integer',
            'season_id'         => 'integer',
            'dungeon_id'        => 'integer',
            'key_level'         => 'integer',
            'completed_at'      => 'datetime',
        ];
    }

    /** @return BelongsTo<UserCharacter, $this> */
    public function userCharacter(): BelongsTo
    {
        return $this->belongsTo(UserCharacter::class);
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return BelongsTo<Dungeon, $this> */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }
}
