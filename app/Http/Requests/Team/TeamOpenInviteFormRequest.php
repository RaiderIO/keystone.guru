<?php

namespace App\Http\Requests\Team;

use App\Models\Team;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * An invite link somebody pasted to get to the invitation it stands for. The code at the end of the link will do too.
 */
class TeamOpenInviteFormRequest extends FormRequest
{
    public const string ERROR_BAG = 'team_open_invite';

    protected $errorBag = self::ERROR_BAG;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'invite_link' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[\Override]
    public function messages(): array
    {
        return [
            'invite_link.required' => __('validation.custom.team_open_invite.required'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && $this->findTeam() === null) {
                    $validator->errors()->add('invite_link', __('validation.custom.team_open_invite.not_found'));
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
        $inviteCode = $this->getInviteCode();

        return $inviteCode === ''
            ? null
            : once(static fn(): ?Team => Team::query()->where('invite_code', $inviteCode)->first());
    }

    private function getInviteCode(): string
    {
        $link = Str::of($this->string('invite_link')->toString())->before('?')->before('#')->trim();

        return $link->contains('/invite/')
            ? $link->after('/invite/')->before('/')->trim()->toString()
            : $link->toString();
    }
}
