<?php

namespace App\Models;

use Database\Factories\UserCharacterSeasonScoreFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The Mythic+ score of a linked character in one season, as Raider.IO reports it. A season without a score has no row.
 *
 * Like the best runs, the scores go when their character is deleted through the model, and not when it is deleted by
 * query.
 *
 * @property int    $id
 * @property int    $user_character_id
 * @property int    $season_id
 * @property float  $score             Above zero
 * @property string $color             The color Raider.IO shows the score in, as #rrggbb. Its scale differs per season.
 *
 * @property UserCharacter $userCharacter
 * @property Season        $season
 *
 * @mixin Eloquent
 */
class UserCharacterSeasonScore extends Model
{
    /** @use HasFactory<UserCharacterSeasonScoreFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_character_id',
        'season_id',
        'score',
        'color',
    ];

    protected function casts(): array
    {
        return [
            'user_character_id' => 'integer',
            'season_id'         => 'integer',
            'score'             => 'float',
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
}
