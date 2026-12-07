<?php

namespace App\Models;

use App\Models\DungeonRoute\DungeonRoutePlayerClass;
use App\Models\DungeonRoute\DungeonRoutePlayerRace;
use App\Models\Traits\SeederModel;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;
use Str;

/**
 * @property int    $id
 * @property int    $class_id Blizzard class ID
 * @property string $key
 * @property string $slug     The url friendly slug of the class, e.g. death-knight
 * @property string $name
 * @property string $color
 *
 * @property string $icon_url Appended
 *
 * @property EloquentCollection<int, CharacterRace>                $races
 * @property EloquentCollection<int, CharacterClassSpecialization> $specializations
 * @property EloquentCollection<int, DungeonRoutePlayerClass>      $dungeonRoutePlayerClasses
 * @property EloquentCollection<int, DungeonRoutePlayerRace>       $dungeonRoutePlayerRaces
 *
 * @mixin Eloquent
 */
class CharacterClass extends Model
{
    use SeederModel;

    public $timestamps = false;

    public $hidden = [
        'pivot',
    ];

    public $fillable = [
        'class_id',
        'key',
        'slug',
        'name',
        'color',
    ];

    protected $appends = ['icon_url'];

    public const string CHARACTER_CLASS_WARRIOR      = 'warrior';
    public const string CHARACTER_CLASS_HUNTER       = 'hunter';
    public const string CHARACTER_CLASS_DEATH_KNIGHT = 'death_knight';
    public const string CHARACTER_CLASS_MAGE         = 'mage';
    public const string CHARACTER_CLASS_PRIEST       = 'priest';
    public const string CHARACTER_CLASS_MONK         = 'monk';
    public const string CHARACTER_CLASS_ROGUE        = 'rogue';
    public const string CHARACTER_CLASS_WARLOCK      = 'warlock';
    public const string CHARACTER_CLASS_SHAMAN       = 'shaman';
    public const string CHARACTER_CLASS_PALADIN      = 'paladin';
    public const string CHARACTER_CLASS_DRUID        = 'druid';
    public const string CHARACTER_CLASS_DEMON_HUNTER = 'demon_hunter';
    public const string CHARACTER_CLASS_EVOKER       = 'evoker';

    // Do NOT change the order of this array!
    public const array ALL = [
        self::CHARACTER_CLASS_WARRIOR,
        self::CHARACTER_CLASS_HUNTER,
        self::CHARACTER_CLASS_DEATH_KNIGHT,
        self::CHARACTER_CLASS_MAGE,
        self::CHARACTER_CLASS_PRIEST,
        self::CHARACTER_CLASS_MONK,
        self::CHARACTER_CLASS_ROGUE,
        self::CHARACTER_CLASS_WARLOCK,
        self::CHARACTER_CLASS_SHAMAN,
        self::CHARACTER_CLASS_PALADIN,
        self::CHARACTER_CLASS_DRUID,
        self::CHARACTER_CLASS_DEMON_HUNTER,
        self::CHARACTER_CLASS_EVOKER,
    ];

    /** Classes without a tank or healer specialization */
    public const array DAMAGE_DEALER_ONLY = [
        self::CHARACTER_CLASS_HUNTER,
        self::CHARACTER_CLASS_MAGE,
        self::CHARACTER_CLASS_ROGUE,
        self::CHARACTER_CLASS_WARLOCK,
    ];

    /**
     * https://stackoverflow.com/a/34485411/771270
     */
    #[Override]
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isDamageDealerOnly(): bool
    {
        return in_array($this->key, self::DAMAGE_DEALER_ONLY, true);
    }

    /**
     * @return string
     */
    public function getIconUrlAttribute(): string
    {
        return ksgAssetImage(sprintf('/classes/%s.png', Str::replace('_', '', $this->key)));
    }

    /**
     * @return HasMany<CharacterClassSpecialization, $this>
     */
    public function specializations(): HasMany
    {
        return $this->hasMany(CharacterClassSpecialization::class);
    }

    /**
     * @return BelongsToMany<CharacterRace, $this>
     */
    public function races(): BelongsToMany
    {
        return $this->belongsToMany(CharacterRace::class, 'character_race_class_couplings');
    }

    /**
     * @return BelongsToMany<DungeonRoutePlayerClass, $this>
     */
    public function dungeonRoutePlayerClasses(): BelongsToMany
    {
        return $this->belongsToMany(DungeonRoutePlayerClass::class);
    }

    /**
     * @return BelongsToMany<DungeonRoutePlayerRace, $this>
     */
    public function dungeonRoutePlayerRaces(): BelongsToMany
    {
        return $this->belongsToMany(DungeonRoutePlayerRace::class);
    }
}
