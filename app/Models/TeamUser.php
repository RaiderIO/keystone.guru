<?php

namespace App\Models;

use App\Models\Team\TeamUserRole;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int          $id
 * @property int          $team_id
 * @property int          $user_id
 * @property TeamUserRole $role
 * @property Carbon       $created_at
 * @property Carbon       $updated_at
 * @property Team         $team
 * @property User         $user
 *
 * @mixin Eloquent
 */
class TeamUser extends Model
{
    protected $fillable = [
        'team_id',
        'user_id',
        'role',
    ];

    protected $with = ['user'];

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => TeamUserRole::class,
        ];
    }
}
