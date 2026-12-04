<?php

namespace App\Http\Requests;

use App\Http\Requests\Traits\ValidatesNotificationUserFilter;
use App\Models\Laratrust\Role;
use App\Service\Notification\NotificationTarget;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AdminToolsNotificationPreviewRequest extends FormRequest
{
    use ValidatesNotificationUserFilter;

    public function authorize(): bool
    {
        return Auth::user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return $this->notificationUserFilterRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->notificationUserFilterMessages();
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateNotificationUserFilterIsNotEmpty($validator);
            },
        ];
    }

    public function getTarget(): NotificationTarget
    {
        return once(fn(): NotificationTarget => NotificationTarget::filter($this->getNotificationUserFilter()));
    }
}
