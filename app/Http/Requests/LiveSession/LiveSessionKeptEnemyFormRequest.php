<?php

namespace App\Http\Requests\LiveSession;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class LiveSessionKeptEnemyFormRequest extends FormRequest
{
    /**
     * Whoever may mark overpulls also decides which enemies are not to be skipped because of them.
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

    /** @return array<string, string> */
    public function rules(): array
    {
        return [
            'enemy_ids'   => 'required|array',
            'enemy_ids.*' => 'integer',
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

                if ($this->getEnemies()->count() !== count($this->getEnemyIds())) {
                    $validator->errors()->add('enemy_ids', __('validation.custom.overpulled_enemies.not_in_mapping_version'));
                }
            },
        ];
    }

    /**
     * @return Collection<int, Enemy>
     */
    public function getEnemies(): Collection
    {
        return once(fn(): Collection => Enemy::query()
            ->whereIn('id', $this->getEnemyIds())
            ->where('mapping_version_id', $this->getDungeonRoute()->mapping_version_id)
            ->orderBy('id')
            ->get());
    }

    /**
     * @return array<int, int>
     */
    private function getEnemyIds(): array
    {
        return array_unique(array_map(intval(...), (array)$this->input('enemy_ids')));
    }

    private function getDungeonRoute(): DungeonRoute
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return $dungeonRoute;
    }
}
