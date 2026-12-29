<?php

namespace App\Models;

use App\Models\Interfaces\CombatLogCriterionModelInterface;
use App\Models\Traits\HasCombatLogCriterion;
use App\Models\Traits\SeederModel;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Str;

/**
 * @property int    $id
 * @property int    $character_class_id Internal ID - not a blizzard ID!
 * @property int    $specialization_id  Blizzard ID
 * @property string $key
 * @property string $name
 *
 * @property string $icon_url Appended
 *
 * @property CharacterClass $class
 *
 * @mixin Eloquent
 */
class CharacterClassSpecialization extends Model implements CombatLogCriterionModelInterface
{
    use HasCombatLogCriterion;
    use SeederModel;

    /** Blizzard specialization IDs of the tank specializations */
    public const array TANK_SPECIALIZATION_IDS = [
        250, // Blood Death Knight
        581, // Vengeance Demon Hunter
        104, // Guardian Druid
        268, // Brewmaster Monk
        66,  // Protection Paladin
        73,  // Protection Warrior
    ];

    /** Blizzard specialization IDs of the healer specializations */
    public const array HEALER_SPECIALIZATION_IDS = [
        105,  // Restoration Druid
        1468, // Preservation Evoker
        270,  // Mistweaver Monk
        65,   // Holy Paladin
        256,  // Discipline Priest
        257,  // Holy Priest
        264,  // Restoration Shaman
    ];

    public $timestamps = false;

    public $hidden = [
        'pivot',
    ];

    public $fillable = [
        'character_class_id',
        'specialization_id',
        'key',
        'name',
    ];

    /**
     * @return string
     */
    public function getIconUrlAttribute(): string
    {
        $className = Str::replace('_', '', $this->class->key);

        return ksgAssetImage(sprintf(
            '/specializations/%s/%s_%s.png',
            $className,
            $className,
            Str::replace('_', '', $this->key),
        ));
    }

    public function getName(): string
    {
        return sprintf('%s - %s', __($this->class->name), __($this->name));
    }

    public function isTank(): bool
    {
        return in_array((int)$this->specialization_id, self::TANK_SPECIALIZATION_IDS, true);
    }

    public function isDamageDealer(): bool
    {
        return !in_array((int)$this->specialization_id, self::TANK_SPECIALIZATION_IDS, true) &&
            !in_array((int)$this->specialization_id, self::HEALER_SPECIALIZATION_IDS, true);
    }

    public function getImageLink(): ?string
    {
        return $this->icon_url;
    }

    /** @return BelongsTo<CharacterClass, $this> */
    public function class(): BelongsTo
    {
        return $this->belongsTo(CharacterClass::class, 'character_class_id');
    }
}
