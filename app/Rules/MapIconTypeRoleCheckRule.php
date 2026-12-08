<?php

namespace App\Rules;

use App\Models\Laratrust\Role;
use App\Models\MapIconType;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MapIconTypeRoleCheckRule implements ValidationRule
{
    /**
     * @param ?User $user The user saving the icon; null (a guest) may not save admin_only icons.
     */
    public function __construct(private readonly ?User $user)
    {
    }

    /**
     * @param  string  $attribute
     * @param  mixed   $value
     * @param  Closure $fail
     * @return void
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null) {
            /** @var MapIconType|null $mapIconType */
            $mapIconType = MapIconType::where('id', $value)->first();

            // Only allow admins to save admin_only icons
            if ($mapIconType === null || $mapIconType->admin_only && !($this->user?->hasRole(Role::ROLE_ADMIN) ?? false)) {
                $fail(__('rules.map_icon_type_role_check_rule.message'));
            }
        }
    }
}
