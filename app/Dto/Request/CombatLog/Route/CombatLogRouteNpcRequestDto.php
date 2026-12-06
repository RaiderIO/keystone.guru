<?php

namespace App\Dto\Request\CombatLog\Route;

use App\Dto\Request\RequestDto;
use App\Models\Enemy;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Carbon;

/**
 * @OA\Schema(schema="CombatLogRouteNpc")
 * @OA\Property(property="npcId", type="integer")
 * @OA\Property(property="spawnUid", type="string")
 * @OA\Property(property="engagedAt", type="string", format="date-time")
 * @OA\Property(property="diedAt", type="string", format="date-time")
 * @OA\Property(property="coord",type="object",ref="#/components/schemas/CombatLogRouteCoord")
 * @implements Arrayable<string, mixed>
 */
class CombatLogRouteNpcRequestDto extends RequestDto implements Arrayable
{
    private Carbon $engagedAtCarbon;

    private Carbon $diedAtCarbon;

    private ?Enemy $resolvedEnemy = null;

    private ?float $resolvedEnemyDistance = null;

    public function __construct(
        public ?int                           $npcId = null,
        public ?string                        $spawnUid = null,
        public ?string                        $engagedAt = null,
        public ?string                        $diedAt = null,
        public ?CombatLogRouteCoordRequestDto $coord = null,
    ) {
    }

    public function getEngagedAt(): Carbon
    {
        return $this->engagedAtCarbon ??
            $this->engagedAtCarbon = $this->parseDateTime(CombatLogRouteRequestDto::DATE_TIME_FORMAT, $this->engagedAt, 'engagedAt');
    }

    public function getDiedAt(): Carbon
    {
        return $this->diedAtCarbon ??
            $this->diedAtCarbon = $this->parseDateTime(CombatLogRouteRequestDto::DATE_TIME_FORMAT, $this->diedAt, 'diedAt');
    }

    public function getUniqueId(): string
    {
        return sprintf('%d-%s', $this->npcId, $this->spawnUid);
    }

    public function getResolvedEnemy(): ?Enemy
    {
        return $this->resolvedEnemy;
    }

    public function setResolvedEnemy(?Enemy $enemy): self
    {
        $this->resolvedEnemy = $enemy;

        return $this;
    }

    /**
     * @return float|null The ingame yards between where this npc was engaged and the enemy it resolved to, null when it resolved to nothing
     */
    public function getResolvedEnemyDistance(): ?float
    {
        return $this->resolvedEnemyDistance;
    }

    public function setResolvedEnemyDistance(?float $resolvedEnemyDistance): self
    {
        $this->resolvedEnemyDistance = $resolvedEnemyDistance;

        return $this;
    }

    public function getCoord(): CombatLogRouteCoordRequestDto
    {
        return $this->requireValue($this->coord, 'coord');
    }

    public function getNpcId(): int
    {
        return $this->requireValue($this->npcId, 'npcId');
    }
}
