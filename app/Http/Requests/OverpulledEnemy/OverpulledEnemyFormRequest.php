<?php

namespace App\Http\Requests\OverpulledEnemy;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;

/**
 * @deprecated Validates the manual overpull marking of {@see \App\Http\Controllers\Ajax\AjaxOverpulledEnemyController}; overpulls
 *             are detected from the combat log by {@see \App\Service\LiveSession\LiveSessionOverpullDetectionService}.
 */
class OverpulledEnemyFormRequest extends FormRequest
{
    /**
     * The session's creator, the route's team and admins mark overpulls, as long as they may view the route.
     */
    public function authorize(): Response
    {
        $gate = Gate::forUser($this->user());

        $dungeonRouteResponse = $gate->inspect('view', $this->getDungeonRoute());
        if ($dungeonRouteResponse->denied()) {
            return $dungeonRouteResponse;
        }

        return $gate->inspect('markOverpulls', $this->route('liveSession'));
    }

    /** @return array<string, array<int, string|Exists>|string> */
    public function rules(): array
    {
        return [
            'kill_zone_id' => [
                'required',
                'integer',
                Rule::exists(KillZone::class, 'id')->where('dungeon_route_id', $this->getDungeonRoute()->id),
            ],
            'enemy_ids'   => 'required|array',
            'enemy_ids.*' => 'integer',
            'no_result'   => 'nullable|bool',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $enemyIds = array_unique(array_map(intval(...), (array)$this->input('enemy_ids')));

                $knownEnemyCount = Enemy::query()
                    ->whereIn('id', $enemyIds)
                    ->where('mapping_version_id', $this->getDungeonRoute()->mapping_version_id)
                    ->count();

                if ($knownEnemyCount !== count($enemyIds)) {
                    $validator->errors()->add('enemy_ids', __('validation.custom.overpulled_enemies.not_in_mapping_version'));
                }
            },
        ];
    }

    public function getKillZone(): KillZone
    {
        return once(fn(): KillZone => KillZone::query()
            ->where('dungeon_route_id', $this->getDungeonRoute()->id)
            ->findOrFail((int)$this->validated('kill_zone_id')));
    }

    private function getDungeonRoute(): DungeonRoute
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return $dungeonRoute;
    }
}
