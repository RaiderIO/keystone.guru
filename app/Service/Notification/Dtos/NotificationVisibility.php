<?php

namespace App\Service\Notification\Dtos;

use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which notification messages one user's in-app feed shows, given their preferences. The feed
 * queries, the unread count and the cached site-wide list all apply this one rule, so the badge
 * cannot count anything the feed does not list.
 *
 * A message that bypasses preferences is always visible.
 */
readonly class NotificationVisibility
{
    /**
     * @param bool               $bypassingOnly    The user switched notifications off entirely.
     * @param array<int, string> $hiddenTypeValues The types the user switched off for the in-app feed.
     */
    public function __construct(
        public bool  $bypassingOnly,
        public array $hiddenTypeValues,
    ) {
    }

    public function isVisible(string $typeValue, bool $bypassesPreferences): bool
    {
        if ($bypassesPreferences) {
            return true;
        }

        if ($this->bypassingOnly) {
            return false;
        }

        return !in_array($typeValue, $this->hiddenTypeValues, true);
    }

    /**
     * @template TQuery of Builder|QueryBuilder
     *
     * @param  TQuery $query A query that selects from or joins notification_messages.
     * @return TQuery
     */
    public function applyTo(Builder|QueryBuilder $query): Builder|QueryBuilder
    {
        if ($this->bypassingOnly) {
            $query->where('notification_messages.bypasses_preferences', true);

            return $query;
        }

        if ($this->hiddenTypeValues === []) {
            return $query;
        }

        $query->where(fn(Builder|QueryBuilder $visibleQuery) => $visibleQuery
            ->whereNotIn('notification_messages.type', $this->hiddenTypeValues)
            ->orWhere('notification_messages.bypasses_preferences', true));

        return $query;
    }
}
