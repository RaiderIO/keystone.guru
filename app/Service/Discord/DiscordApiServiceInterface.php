<?php

namespace App\Service\Discord;

/**
 * Posts to a Discord webhook. A post never throws and never outlasts `keystoneguru.webhook.discord.timeout`; one that
 * Discord did not accept is logged and returns false, or null when Discord may have accepted it without answering.
 */
interface DiscordApiServiceInterface
{
    /**
     * @param  array<int, array<string, mixed>> $embeds
     * @return bool|null                        Whether Discord accepted the message; null when its answer never came
     */
    public function sendMessage(
        string  $webhookUrl,
        string  $message,
        ?string $username = null,
        array   $embeds = [],
    ): ?bool;

    /**
     * @param  array<int, array<string, mixed>> $embeds
     * @return bool|null                        Whether Discord accepted the embeds; null when its answer never came
     */
    public function sendEmbeds(string $webhookUrl, array $embeds): ?bool;
}
