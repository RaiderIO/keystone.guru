<?php

namespace App\Http\Requests\Traits;

use App\Models\GameVersion\GameVersion;
use App\Models\Patreon\PatreonBenefit;
use App\Service\Notification\Dtos\NotificationUserFilter;
use Illuminate\Validation\Validator;

/**
 * The activity filters an admin can narrow a notification's audience with, shared by the send and
 * the matched-user preview so both read the form the same way.
 */
trait ValidatesNotificationUserFilter
{
    public const int FILTER_CREATED_ROUTE_DAYS_MAX    = 365;
    public const int FILTER_MINIMUM_PUBLIC_ROUTES_MAX = 1000;

    public function getPatreonBenefit(): ?PatreonBenefit
    {
        return once(fn(): ?PatreonBenefit => $this->filled('filter_patreon_benefit_id')
            ? PatreonBenefit::query()->findOrFail($this->integer('filter_patreon_benefit_id'))
            : null);
    }

    public function getGameVersion(): ?GameVersion
    {
        return once(fn(): ?GameVersion => $this->filled('filter_game_version_id')
            ? GameVersion::query()->findOrFail($this->integer('filter_game_version_id'))
            : null);
    }

    public function getNotificationUserFilter(): NotificationUserFilter
    {
        return once(fn(): NotificationUserFilter => new NotificationUserFilter(
            createdRouteWithinDays: $this->filled('filter_created_route_days') ? $this->integer('filter_created_route_days') : null,
            patronsOnly: $this->boolean('filter_patrons_only'),
            patreonBenefitId: $this->getPatreonBenefit()?->id,
            gameVersionId: $this->getGameVersion()?->id,
            minimumPublicRoutes: $this->filled('filter_minimum_public_routes') ? $this->integer('filter_minimum_public_routes') : null,
        ));
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function notificationUserFilterRules(): array
    {
        return [
            'filter_created_route_days'    => ['nullable', 'integer', 'min:1', sprintf('max:%d', self::FILTER_CREATED_ROUTE_DAYS_MAX)],
            'filter_patrons_only'          => ['nullable', 'boolean'],
            'filter_patreon_benefit_id'    => ['nullable', 'integer', 'exists:patreon_benefits,id'],
            'filter_game_version_id'       => ['nullable', 'integer', 'exists:game_versions,id'],
            'filter_minimum_public_routes' => ['nullable', 'integer', 'min:1', sprintf('max:%d', self::FILTER_MINIMUM_PUBLIC_ROUTES_MAX)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function notificationUserFilterMessages(): array
    {
        return [
            'filter_patreon_benefit_id.exists' => __('validation.custom.notification.filter_patreon_benefit_unknown'),
            'filter_game_version_id.exists'    => __('validation.custom.notification.filter_game_version_unknown'),
        ];
    }

    protected function validateNotificationUserFilterIsNotEmpty(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if ($this->getNotificationUserFilter()->isEmpty()) {
            $validator->errors()->add('filter', __('validation.custom.notification.filter_required'));
        }
    }
}
