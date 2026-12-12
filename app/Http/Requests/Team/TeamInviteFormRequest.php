<?php

namespace App\Http\Requests\Team;

use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A team invitation, named by the invite code in the URL. An unknown code is not found.
 */
class TeamInviteFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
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
                if ($this->findTeam() === null) {
                    throw new NotFoundHttpException(__('controller.team.flash.unable_to_find_team_for_invite_code'));
                }
            },
        ];
    }

    public function getTeam(): Team
    {
        return $this->findTeam() ?? throw new LogicException('after() lets no request through without a team');
    }

    private function findTeam(): ?Team
    {
        return once(fn(): ?Team => Team::query()->where('invite_code', (string)$this->route('invitecode'))->first());
    }
}
