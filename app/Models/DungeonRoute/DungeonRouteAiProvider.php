<?php

namespace App\Models\DungeonRoute;

use Illuminate\Support\Str;

/**
 * The provider of the model that created a route through the MCP server, as stored in `dungeon_routes`.`ai_provider`.
 * Both the model id and the client name are self-declared by the client, so this is a best guess, never a security
 * decision.
 */
enum DungeonRouteAiProvider: string
{
    case Anthropic = 'anthropic';
    case OpenAi    = 'openai';
    case Google    = 'google';
    case Other     = 'other';
    case Unknown   = 'unknown';

    /**
     * The model id the agent reported wins; without one only a first-party client's name says who is behind it.
     */
    public static function resolve(?string $model, ?string $clientName): self
    {
        if (trim($model ?? '') !== '') {
            return self::fromModel($model);
        }

        return self::fromClientName($clientName);
    }

    /**
     * Classifies a model id such as "claude-opus-5-5", "gpt-5", "o3-mini" or "gemini-2.5-pro", including the
     * provider-qualified forms routers and clouds use ("anthropic/claude-sonnet-4", "us.anthropic.claude-...",
     * "publishers/google/models/gemini-...").
     */
    public static function fromModel(?string $model): self
    {
        $model = strtolower(trim($model ?? ''));
        if ($model === '') {
            return self::Unknown;
        }

        $modelName = Str::afterLast($model, '/');

        return match (true) {
            str_contains($model, 'anthropic'),
            str_contains($modelName, 'claude') => self::Anthropic,
            str_contains($model, 'openai'),
            preg_match('/^(gpt|chatgpt|codex|o\d+(-|$))/', $modelName) === 1 => self::OpenAi,
            str_contains($model, 'google'),
            preg_match('/^(gemini|gemma)/', $modelName) === 1 => self::Google,
            default                                           => self::Other,
        };
    }

    /**
     * Classifies the name an OAuth client registered itself with. Only a first-party client - "Claude Code
     * (server name)", "claude.ai", "Codex", "ChatGPT", "Gemini CLI" - names its provider; any other client can run any
     * model, so it is unknown.
     */
    public static function fromClientName(?string $clientName): self
    {
        $clientName = strtolower(trim($clientName ?? ''));

        return match (true) {
            str_starts_with($clientName, 'claude') => self::Anthropic,
            str_starts_with($clientName, 'codex'),
            str_starts_with($clientName, 'chatgpt'),
            str_starts_with($clientName, 'openai') => self::OpenAi,
            str_starts_with($clientName, 'gemini') => self::Google,
            default                                => self::Unknown,
        };
    }
}
