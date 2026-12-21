<?php

namespace App\Http\Requests\LiveSession;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\LiveSession\LiveSession;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Teapot\StatusCode;

/**
 * The live session page of a route the viewer may view. An expired session is gone; a session of another route is
 * not found. The optional {title} segment sits between the route and the session, so scoped bindings cannot pair them.
 */
class LiveSessionViewFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('view', $this->getDungeonRoute());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (): void {
                $liveSession = $this->getLiveSession();

                if (Gate::forUser($this->user())->denies('view', $liveSession)) {
                    throw new HttpException(StatusCode::GONE);
                }

                if ($liveSession->dungeon_route_id !== $this->getDungeonRoute()->id) {
                    throw new NotFoundHttpException();
                }
            },
        ];
    }

    public function mayMarkOverpulls(): bool
    {
        return Gate::forUser($this->user())->allows('markOverpulls', $this->getLiveSession());
    }

    public function getDungeonRoute(): DungeonRoute
    {
        /** @var DungeonRoute */
        return $this->route('dungeonroute');
    }

    public function getLiveSession(): LiveSession
    {
        /** @var LiveSession */
        return $this->route('liveSession');
    }
}
