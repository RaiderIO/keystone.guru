<?php

namespace App\Http\Requests\Profile;

use App\Models\UserSocialLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The page between a creator's social link and the site it points at. A stored link that is not a valid link for its
 * platform has nowhere to lead to, and is not found.
 */
class ProfileLeaveToSocialLinkFormRequest extends FormRequest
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
                if ($this->getSocialLink()->getHref() === null) {
                    throw new NotFoundHttpException();
                }
            },
        ];
    }

    public function getSocialLink(): UserSocialLink
    {
        /** @var UserSocialLink */
        return $this->route('socialLink');
    }
}
