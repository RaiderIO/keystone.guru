<?php

namespace App\Models\Team;

use App\Models\CharacterClass;
use App\Models\CharacterClassSpecialization;
use App\Models\User;
use Database\Factories\Team\TeamLineupSlotFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int      $id
 * @property int      $team_lineup_id
 * @property int      $position                          1 (the tank) up to and including 5
 * @property int      $character_class_id
 * @property int      $character_class_specialization_id
 * @property int|null $user_id                           The team member who plays this slot, null when that is left open
 *
 * @property TeamLineup                   $teamLineup
 * @property CharacterClass               $characterClass
 * @property CharacterClassSpecialization $characterClassSpecialization
 * @property User|null                    $user
 *
 * @mixin Eloquent
 */
class TeamLineupSlot extends Model
{
    /** @use HasFactory<TeamLineupSlotFactory> */
    use HasFactory;

    public const int POSITION_TANK = 1;

    public const int POSITION_LAST = 5;

    public $timestamps = false;

    protected $fillable = [
        'team_lineup_id',
        'position',
        'character_class_id',
        'character_class_specialization_id',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'team_lineup_id'                    => 'integer',
            'position'                          => 'integer',
            'character_class_id'                => 'integer',
            'character_class_specialization_id' => 'integer',
            'user_id'                           => 'integer',
        ];
    }

    /** @return BelongsTo<TeamLineup, $this> */
    public function teamLineup(): BelongsTo
    {
        return $this->belongsTo(TeamLineup::class);
    }

    /** @return BelongsTo<CharacterClass, $this> */
    public function characterClass(): BelongsTo
    {
        return $this->belongsTo(CharacterClass::class);
    }

    /** @return BelongsTo<CharacterClassSpecialization, $this> */
    public function characterClassSpecialization(): BelongsTo
    {
        return $this->belongsTo(CharacterClassSpecialization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
