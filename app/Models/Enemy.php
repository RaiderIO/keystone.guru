<?php

namespace App\Models;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Interfaces\HasLatLngInterface;
use App\Models\Mapping\CloneForNewMappingVersionNoRelations;
use App\Models\Mapping\MappingModelCloneableInterface;
use App\Models\Mapping\MappingModelInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcType;
use App\Models\Traits\HasLatLng;
use App\Models\Traits\Reportable;
use App\Models\Traits\SeederModel;
use Database\Factories\EnemyFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int         $id
 * @property int         $mapping_version_id
 * @property int|null    $enemy_pack_id
 * @property int|null    $enemy_patrol_id
 * @property int|null    $enemy_forces_checkpoint_id    The mapper-defined group of enemies (e.g. a corridor) this enemy belongs to
 * @property int|null    $npc_id
 * @property int         $floor_id
 * @property int|null    $mdt_id                        The ID in MDT (clone index) that this enemy is coupled to
 * @property int|null    $mdt_npc_id                    The ID of the NPC in MDT that this enemy is coupled to. Usually this will be the same - but MDT sometimes makes mistakes which will require a different NPC to be coupled.
 * @property int|null    $exclusive_enemy_id            The ID of the enemy that this enemy is exclusive to. This means that this enemy will not be selectable if the exclusive enemy is selected in a pull.
 * @property int|null    $mdt_scale                     The scale that MDT assigned to this particular enemy.
 * @property string|null $mdt_x                         The X position that MDT assigned to this enemy on import.
 * @property string|null $mdt_y                         The Y position that MDT assigned to this enemy on import.
 * @property string      $seasonal_type                 The type of seasonal effect this enemy has. Awakened to signify an Awakened enemy, Inspiring to signify an Inspiring enemy
 * @property int|null    $seasonal_index                Shows/hides this enemy based on the seasonal index as defined in Affix Group. If they match, the enemy is shown, otherwise hidden. If not set enemy is always shown.
 * @property int         $mdt_npc_index                 The index of the NPC in MDT (not saved in DB)
 * @property int         $enemy_id                      Only used for temp MDT enemies (not saved in DB)
 * @property bool        $is_mdt                        Only used for temp MDT enemies (not saved in DB)
 * @property string|null $teeming
 * @property string      $faction
 * @property bool        $required
 * @property bool        $skippable
 * @property bool        $hyper_respawn
 * @property int|null    $kill_priority                 Used for determining the group in which enemies are scanned for and killed when parsing a combat log. Null = default, negative = lower priority, positive = higher priority
 * @property int|null    $enemy_forces_override
 * @property int|null    $enemy_forces_override_teeming
 * @property int|null    $dungeon_difficulty            Show this enemy only in this difficulty setting (null is show always)
 * @property float       $lat
 * @property float       $lng
 *
 * @property EnemyPack|null             $enemyPack
 * @property Npc|null                   $npc
 * @property Floor                      $floor
 * @property EnemyPatrol|null           $enemyPatrol
 * @property EnemyForcesCheckpoint|null $enemyForcesCheckpoint
 * @property Enemy|null                 $exclusiveEnemy
 * @property MappingVersion             $mappingVersion
 *
 * @mixin Eloquent
 */
class Enemy extends Model implements MappingModelCloneableInterface, MappingModelInterface, HasLatLngInterface
{
    /** @use HasFactory<EnemyFactory> */
    use HasFactory;

    use CloneForNewMappingVersionNoRelations;
    use HasLatLng;
    use Reportable;
    use SeederModel;

    protected $fillable = [
        'id',
        'mapping_version_id',
        'floor_id',
        'enemy_pack_id',
        'enemy_patrol_id',
        'enemy_forces_checkpoint_id',
        'npc_id',
        'mdt_id',
        'mdt_npc_id',
        'exclusive_enemy_id',
        'mdt_scale',
        'mdt_x',
        'mdt_y',
        'seasonal_index',
        'seasonal_type',
        'teeming',
        'faction',
        'required',
        'skippable',
        'hyper_respawn',
        'kill_priority',
        'enemy_forces_override',
        'enemy_forces_override_teeming',
        'dungeon_difficulty',
        'lat',
        'lng',
    ];

    public $with = [
        'npc',
    ];

    public $hidden = [
        'mdt_scale',
        'mdt_x',
        'mdt_y',
        'mappingVersion',
        'floor',
        'laravel_through_key',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'id'                         => 'integer',
            'mapping_version_id'         => 'integer',
            'floor_id'                   => 'integer',
            'npc_id'                     => 'integer',
            'mdt_id'                     => 'integer',
            'mdt_npc_id'                 => 'integer',
            'exclusive_enemy_id'         => 'integer',
            'mdt_scale'                  => 'double',
            'enemy_pack_id'              => 'integer',
            'enemy_patrol_id'            => 'integer',
            'enemy_forces_checkpoint_id' => 'integer',
            'required'                   => 'integer',
            'skippable'                  => 'integer',
            'hyper_respawn'              => 'integer',
            'lat'                        => 'double',
            'lng'                        => 'double',
            'kill_priority'              => 'integer',
        ];
    }

    public const SEASONAL_TYPE_BEGUILING           = 'beguiling';
    public const SEASONAL_TYPE_AWAKENED            = 'awakened';
    public const SEASONAL_TYPE_INSPIRING           = 'inspiring';
    public const SEASONAL_TYPE_TORMENTED           = 'tormented';
    public const SEASONAL_TYPE_ENCRYPTED           = 'encrypted';
    public const SEASONAL_TYPE_MDT_PLACEHOLDER     = 'mdt_placeholder';
    public const SEASONAL_TYPE_SHROUDED            = 'shrouded';
    public const SEASONAL_TYPE_SHROUDED_ZUL_GAMUX  = 'shrouded_zul_gamux';
    public const SEASONAL_TYPE_NO_SHROUDED         = 'no_shrouded';
    public const SEASONAL_TYPE_REQUIRES_ACTIVATION = 'requires_activation';

    public const SEASONAL_TYPE_ALL = [
        self::SEASONAL_TYPE_BEGUILING,
        self::SEASONAL_TYPE_AWAKENED,
        self::SEASONAL_TYPE_INSPIRING,
        self::SEASONAL_TYPE_TORMENTED,
        self::SEASONAL_TYPE_ENCRYPTED,
        self::SEASONAL_TYPE_MDT_PLACEHOLDER,
        self::SEASONAL_TYPE_SHROUDED,
        self::SEASONAL_TYPE_SHROUDED_ZUL_GAMUX,
        self::SEASONAL_TYPE_NO_SHROUDED,
        self::SEASONAL_TYPE_REQUIRES_ACTIVATION,
    ];

    /**
     * The seasonal types whose enemies only show up while a route runs the affix.
     */
    private const array SEASONAL_TYPE_REQUIRED_AFFIX = [
        self::SEASONAL_TYPE_BEGUILING => Affix::AFFIX_BEGUILING,
        self::SEASONAL_TYPE_AWAKENED  => Affix::AFFIX_AWAKENED,
        self::SEASONAL_TYPE_TORMENTED => Affix::AFFIX_TORMENTED,
        self::SEASONAL_TYPE_ENCRYPTED => Affix::AFFIX_ENCRYPTED,
    ];

    public const TEEMING_VISIBLE = 'visible';
    public const TEEMING_HIDDEN  = 'hidden';

    public const TEEMING_ALL = [
        self::TEEMING_VISIBLE,
        self::TEEMING_HIDDEN,
    ];

    public const DISPLAY_TYPE_ENEMY_PORTRAIT  = 'enemy_portrait';
    public const DISPLAY_TYPE_NPC_CLASS       = 'npc_class';
    public const DISPLAY_TYPE_NPC_TYPE        = 'npc_type';
    public const DISPLAY_TYPE_ENEMY_FORCES    = 'enemy_forces';
    public const DISPLAY_TYPE_ENEMY_GROUP     = 'enemy_group';
    public const DISPLAY_TYPE_ENEMY_SKIPPABLE = 'enemy_skippable';

    public const DISPLAY_TYPE_DEFAULT = self::DISPLAY_TYPE_ENEMY_PORTRAIT;

    public const DISPLAY_TYPE_ALL = [
        self::DISPLAY_TYPE_ENEMY_PORTRAIT,
        self::DISPLAY_TYPE_NPC_CLASS,
        self::DISPLAY_TYPE_NPC_TYPE,
        self::DISPLAY_TYPE_ENEMY_FORCES,
        self::DISPLAY_TYPE_ENEMY_GROUP,
        self::DISPLAY_TYPE_ENEMY_SKIPPABLE,
    ];

    /**
     * The enemy_display_type cookie is written by the front-end, so it may hold an empty string or
     * a value an older client wrote; the front-end renders anything it does not recognise as
     * npc_class, so a malformed value must not be handed through.
     */
    public static function sanitizeDisplayType(mixed $displayType): string
    {
        return is_string($displayType) && in_array($displayType, self::DISPLAY_TYPE_ALL, true)
            ? $displayType
            : self::DISPLAY_TYPE_DEFAULT;
    }

    public function getMdtNpcId(): ?int
    {
        return $this->mdt_npc_id ?? $this->npc_id;
    }

    /** @return BelongsTo<MappingVersion, $this> */
    public function mappingVersion(): BelongsTo
    {
        return $this->belongsTo(MappingVersion::class);
    }

    /** @return BelongsTo<EnemyPack, $this> */
    public function enemyPack(): BelongsTo
    {
        return $this->belongsTo(EnemyPack::class);
    }

    /** @return BelongsTo<EnemyPatrol, $this> */
    public function enemyPatrol(): BelongsTo
    {
        return $this->belongsTo(EnemyPatrol::class);
    }

    /** @return BelongsTo<EnemyForcesCheckpoint, $this> */
    public function enemyForcesCheckpoint(): BelongsTo
    {
        return $this->belongsTo(EnemyForcesCheckpoint::class);
    }

    /** @return BelongsTo<Npc, $this> */
    public function npc(): BelongsTo
    {
        return $this->belongsTo(Npc::class);
    }

    /** @return BelongsTo<Floor, $this> */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    /** @return BelongsTo<Enemy, $this> */
    public function exclusiveEnemy(): BelongsTo
    {
        return $this->belongsTo(Enemy::class, 'exclusive_enemy_id');
    }

    public function getDungeonId(): ?int
    {
        return $this->floor->dungeon_id;
    }

    public function getUniqueKey(): string
    {
        return sprintf('%d-%d', $this->getMdtNpcId(), $this->mdt_id);
    }

    /**
     * Whether the route editor hides this enemy on the route from anyone but a map admin, so that a pull cannot kill
     * it - Enemy.shouldBeIgnored() of the front-end. Expects the npc relation and the route's affix groups loaded.
     *
     * @param bool $isLinkedToLastBoss whether the enemy shares its pack with the dungeon's final boss
     * @param bool $isPulled           whether a pull of the route kills the enemy
     */
    public function isIgnoredOnDungeonRoute(DungeonRoute $dungeonRoute, bool $isLinkedToLastBoss, bool $isPulled): bool
    {
        if ($this->npc?->isAwakened() && $isLinkedToLastBoss && !$isPulled) {
            return true;
        }

        $hasShroudedAffix = $dungeonRoute->hasUniqueAffix(Affix::AFFIX_SHROUDED);
        $requiredAffix    = self::SEASONAL_TYPE_REQUIRED_AFFIX[$this->seasonal_type] ?? null;

        if (($requiredAffix !== null && !$dungeonRoute->hasUniqueAffix($requiredAffix)) ||
            ($this->seasonal_type === self::SEASONAL_TYPE_NO_SHROUDED && $hasShroudedAffix) ||
            $this->seasonal_type === self::SEASONAL_TYPE_MDT_PLACEHOLDER) {
            return true;
        }

        // MDT tags the regular enemy the Nathrezim Infiltrator/Zul'Gamux replaces as shrouded too; only those two NPCs
        // depend on the affix
        if ($this->seasonal_type === self::SEASONAL_TYPE_SHROUDED && !$hasShroudedAffix &&
            in_array($this->npc?->id, [Npc::NPC_ID_NATHREZIM_INFILTRATOR, Npc::NPC_ID_ZUL_GAMUX], true)) {
            return true;
        }

        if ($this->dungeon_difficulty !== null) {
            return (int)$dungeonRoute->dungeon_difficulty !== (int)$this->dungeon_difficulty;
        }

        return $this->npc?->npc_type_id === NpcType::CRITTER;
    }
}
