<?php

namespace App\Http\Requests;

use App\Models\Patreon\PatreonBenefit;
use App\Models\Team;
use App\Models\User;
use App\Rules\ValidUtf8Rule;
use App\Rules\VanityKeyRule;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Override;

class TeamFormRequest extends FormRequest
{
    /**
     * Anyone logged in may create a team; changing one's details takes a team moderator or a site admin.
     */
    public function authorize(): bool
    {
        $team = $this->route('team');

        return $team instanceof Team
            ? Gate::forUser($this->user())->allows('update', $team)
            : $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('vanity_key')) {
            $vanityKey = strtolower(trim((string)$this->get('vanity_key')));

            $this->merge(['vanity_key' => $vanityKey === '' ? null : $vanityKey]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Team|null $team */
        $team = $this->route('team');

        if ($team === null) {
            $nameRules = ['required', 'string', new ValidUtf8Rule(), 'max:32', 'unique:teams'];
        } else {
            $nameRules = [new ValidUtf8Rule(), Rule::unique('teams')->ignore($team)];
        }

        /** @var User|null $user */
        $user            = Auth::user();
        $canSetVanityKey = $user !== null && $user->hasPatreonBenefit(PatreonBenefit::CUSTOM_URLS);

        return [
            'name'        => $nameRules,
            'description' => ['string', 'nullable', new ValidUtf8Rule(), 'max:255'],
            'vanity_key'  => $canSetVanityKey
                ? ['nullable', 'string', new VanityKeyRule(Team::class, $team, Team::RESERVED_VANITY_KEYS, publicKeyIsPrefix: true)]
                : ['prohibited'],
            'logo' => [
                'nullable',
                File::image()
                    ->min(1)
                    ->max(500)
                    ->dimensions(Rule::dimensions()->maxWidth(512)->maxHeight(512))
                    ->extensions([
                        'jpg',
                        'jpeg',
                        'png',
                    ]),
            ],
        ];
    }

    /**
     * The form that changes a team's details is on the settings tab of its page.
     */
    #[Override]
    protected function getRedirectUrl(): string
    {
        $team = $this->route('team');

        return $team instanceof Team
            ? sprintf('%s#settings', route('team.edit', $team))
            : parent::getRedirectUrl();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'vanity_key.prohibited' => __('validation.custom.vanity_key.prohibited'),
        ];
    }
}
