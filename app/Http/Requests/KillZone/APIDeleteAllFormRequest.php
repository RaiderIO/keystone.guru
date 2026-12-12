<?php

namespace App\Http\Requests\KillZone;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class APIDeleteAllFormRequest extends FormRequest
{
    /**
     * Edit rights on the route in the URL.
     */
    public function authorize(): Response
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute');

        return Gate::forUser($this->user())->inspect('edit', $dungeonRoute);
    }

    /** @return array<string, array<int, string>|string> */
    public function rules(): array
    {
        return [
            'confirm' => [
                'required',
                'in:yes',
            ],
        ];
    }
}
