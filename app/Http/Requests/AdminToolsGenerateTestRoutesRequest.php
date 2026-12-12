<?php

namespace App\Http\Requests;

use App\Service\DungeonRoute\TestDungeonRouteGeneratorServiceInterface;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The admin test route generator, which does not exist where the environment does not allow test routes.
 */
class AdminToolsGenerateTestRoutesRequest extends FormRequest
{
    public function authorize(): Response
    {
        return app(TestDungeonRouteGeneratorServiceInterface::class)->isAvailable()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
