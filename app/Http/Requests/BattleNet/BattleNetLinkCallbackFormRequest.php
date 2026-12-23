<?php

namespace App\Http\Requests\BattleNet;

use App\Models\User;
use App\Service\ReadOnlyMode\ReadOnlyModeServiceInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Override;

/**
 * Battle.net sending the user back after they gave, or refused, permission to read their characters.
 */
class BattleNetLinkCallbackFormRequest extends FormRequest
{
    private ?PendingBattleNetLink $pendingLink = null;

    /** The read-only middleware lets every GET through, and this one writes. */
    public function authorize(ReadOnlyModeServiceInterface $readOnlyModeService): bool
    {
        return !$readOnlyModeService->isReadOnlyForUser($this->user());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'state' => [
                'bail',
                'required',
                'string',
                function (string $attribute, mixed $value, callable $fail): void {
                    /** @var User $user */
                    $user = $this->user();

                    if ($this->pendingLink?->isFor($user, $value) !== true) {
                        $fail('controller.battlenet.flash.session_expired')->translate();
                    }
                },
            ],
            // Battle.net sends an `error` instead of a `code` when the user refuses
            'code' => ['required', 'string'],
        ];
    }

    /** The region chosen when the link was started. */
    public function getRegion(): string
    {
        // The state rule rejects a request without a pending link
        assert($this->pendingLink !== null);

        return $this->pendingLink->region;
    }

    public function getCode(): string
    {
        return $this->validated('code');
    }

    #[Override]
    protected function prepareForValidation(): void
    {
        $this->pendingLink = PendingBattleNetLink::pull($this->session());
    }

    #[Override]
    protected function failedAuthorization(): never
    {
        $this->redirectToProfile('controller.battlenet.flash.read_only_mode_enabled');
    }

    #[Override]
    protected function failedValidation(Validator $validator): never
    {
        $this->redirectToProfile($validator->errors()->has('state') ?
            'controller.battlenet.flash.session_expired' :
            'controller.battlenet.flash.link_cancelled');
    }

    /**
     * @throws HttpResponseException
     */
    private function redirectToProfile(string $warningKey): never
    {
        throw new HttpResponseException(
            redirect()->route('profile.edit')->withFragment('battlenet')->with('warning', __($warningKey)),
        );
    }
}
