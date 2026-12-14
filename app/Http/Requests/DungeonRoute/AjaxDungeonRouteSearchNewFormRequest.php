<?php

namespace App\Http\Requests\DungeonRoute;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Override;

class AjaxDungeonRouteSearchNewFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Auth::user()->hasRole(["user", "admin"]);
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->findMappingVersion() === null) {
                    $validator->errors()->add('dungeon', __('validation.custom.dungeon_route_search.no_mapping_version'));
                }
            },
        ];
    }

    /**
     * The current mapping version of the URL's dungeon for the URL's game version, which the search runs on.
     */
    public function getMappingVersion(): MappingVersion
    {
        /** @var MappingVersion $mappingVersion */
        $mappingVersion = $this->findMappingVersion();

        return $mappingVersion;
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    protected function failedValidation(Validator $validator)
    {
        $errors = new ValidationException($validator)->errors();

        throw new HttpResponseException(
            response()->json(['data' => $errors], 422),
        );
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $enemyPairRules = [
            'bail',
            'string',
            'regex:/^\d+;\d+$/',
            function (string $attribute, mixed $value, Closure $fail) {
                [$npcId, $mdtId] = explode(';', $value);

                $exists = DB::table('enemies')
                    ->where('npc_id', $npcId)
                    ->where('mdt_id', $mdtId)
                    ->exists();

                if (!$exists) {
                    $fail("Enemy pair '{$value}' does not exist.");
                }
            },
        ];

        return [
            'offset'            => 'integer|nullable',
            'limit'             => 'integer|nullable|max:10',
            'minMythicLevel'    => 'integer|nullable',
            'maxMythicLevel'    => 'integer|nullable',
            'title'             => 'string|nullable',
            'username'          => 'string|nullable',
            'includedEnemies'   => 'array|nullable',
            'includedEnemies.*' => $enemyPairRules,
            'excludedEnemies'   => 'array|nullable',
            'excludedEnemies.*' => $enemyPairRules,
        ];
    }

    private function findMappingVersion(): ?MappingVersion
    {
        return once(function (): ?MappingVersion {
            /** @var Dungeon $dungeon */
            $dungeon = $this->route('dungeon');
            /** @var GameVersion $gameVersion */
            $gameVersion = $this->route('gameVersion');

            return $dungeon->getCurrentMappingVersionForGameVersion($gameVersion);
        });
    }
}
