<?php

namespace App\Service\Discord;

/**
 * Posts to a Discord webhook. A post never throws and never outlasts `keystoneguru.webhook.discord.timeout`; one that
 * Discord did not accept is logged and returns false.
 */
interface DiscordApiServiceInterface
{
    /**
     * @param  array<int, array<string, mixed>> $embeds
     * @return bool                             Whether Discord accepted the message
     */
    public function sendMessage(
        string  $webhookUrl,
        string  $message,
        ?string $username = null,
        array   $embeds = [],
    ): bool;

    /**
     * @param  array<int, array<string, mixed>> $embeds
     * @return bool                             Whether Discord accepted the embeds
     */
    public function sendEmbeds(string $webhookUrl, array $embeds): bool;
}
