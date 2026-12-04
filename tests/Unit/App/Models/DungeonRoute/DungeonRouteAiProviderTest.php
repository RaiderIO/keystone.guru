<?php

namespace Tests\Unit\App\Models\DungeonRoute;

use App\Models\DungeonRoute\DungeonRouteAiProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('DungeonRouteAiProvider')]
final class DungeonRouteAiProviderTest extends TestCase
{
    #[Test]
    #[DataProvider('modelProvider')]
    public function fromModel_givenModel_returnsExpectedProvider(?string $model, DungeonRouteAiProvider $expected): void
    {
        // Act
        $result = DungeonRouteAiProvider::fromModel($model);

        // Assert
        $this->assertSame($expected, $result);
    }

    /** @return array<string, array{0: string|null, 1: DungeonRouteAiProvider}> */
    public static function modelProvider(): array
    {
        return [
            'claude opus'         => ['claude-opus-5-5', DungeonRouteAiProvider::Anthropic],
            'claude upper case'   => ['  Claude-Sonnet-4-5 ', DungeonRouteAiProvider::Anthropic],
            'claude via router'   => ['anthropic/claude-sonnet-4', DungeonRouteAiProvider::Anthropic],
            'claude on bedrock'   => ['us.anthropic.claude-3-5-sonnet-20241022-v2:0', DungeonRouteAiProvider::Anthropic],
            'anthropic-qualified' => ['anthropic/next-model', DungeonRouteAiProvider::Anthropic],
            'gpt'                 => ['gpt-5', DungeonRouteAiProvider::OpenAi],
            'gpt codex'           => ['gpt-5.1-codex', DungeonRouteAiProvider::OpenAi],
            'codex'               => ['codex-mini-latest', DungeonRouteAiProvider::OpenAi],
            'chatgpt'             => ['chatgpt-4o-latest', DungeonRouteAiProvider::OpenAi],
            'o-series'            => ['o3-mini', DungeonRouteAiProvider::OpenAi],
            'bare o-series'       => ['o1', DungeonRouteAiProvider::OpenAi],
            'openai via router'   => ['openai/gpt-oss-120b', DungeonRouteAiProvider::OpenAi],
            'openai-qualified'    => ['openai/davinci-002', DungeonRouteAiProvider::OpenAi],
            'gemini'              => ['gemini-2.5-pro', DungeonRouteAiProvider::Google],
            'gemma'               => ['gemma-3-27b-it', DungeonRouteAiProvider::Google],
            'gemini on vertex'    => ['publishers/google/models/gemini-2.0-flash', DungeonRouteAiProvider::Google],
            'google-qualified'    => ['google/palm-2-chat-bison', DungeonRouteAiProvider::Google],
            'other model'         => ['llama-3.3-70b', DungeonRouteAiProvider::Other],
            'o without a version' => ['opus', DungeonRouteAiProvider::Other],
            'mistral via router'  => ['mistralai/mistral-large', DungeonRouteAiProvider::Other],
            'blank model'         => ['   ', DungeonRouteAiProvider::Unknown],
            'no model'            => [null, DungeonRouteAiProvider::Unknown],
        ];
    }

    #[Test]
    #[DataProvider('clientNameProvider')]
    public function fromClientName_givenClientName_returnsExpectedProvider(?string $clientName, DungeonRouteAiProvider $expected): void
    {
        // Act
        $result = DungeonRouteAiProvider::fromClientName($clientName);

        // Assert
        $this->assertSame($expected, $result);
    }

    /** @return array<string, array{0: string|null, 1: DungeonRouteAiProvider}> */
    public static function clientNameProvider(): array
    {
        return [
            'claude code'               => ['Claude Code (ksg-local)', DungeonRouteAiProvider::Anthropic],
            'claude.ai'                 => ['claude.ai', DungeonRouteAiProvider::Anthropic],
            'codex'                     => ['Codex', DungeonRouteAiProvider::OpenAi],
            'chatgpt'                   => ['ChatGPT', DungeonRouteAiProvider::OpenAi],
            'openai client'             => ['OpenAI codex-cli', DungeonRouteAiProvider::OpenAi],
            'gemini cli'                => ['Gemini CLI', DungeonRouteAiProvider::Google],
            'third party naming claude' => ['MCP probe (Claude Code verification)', DungeonRouteAiProvider::Unknown],
            'third party client'        => ['Cursor', DungeonRouteAiProvider::Unknown],
            'no client'                 => [null, DungeonRouteAiProvider::Unknown],
        ];
    }

    #[Test]
    #[DataProvider('resolveProvider')]
    public function resolve_givenModelAndClientName_returnsExpectedProvider(?string $model, ?string $clientName, DungeonRouteAiProvider $expected): void
    {
        // Act
        $result = DungeonRouteAiProvider::resolve($model, $clientName);

        // Assert
        $this->assertSame($expected, $result);
    }

    /** @return array<string, array{0: string|null, 1: string|null, 2: DungeonRouteAiProvider}> */
    public static function resolveProvider(): array
    {
        return [
            'model wins over a first-party client' => ['gpt-5', 'Claude Code', DungeonRouteAiProvider::OpenAi],
            'model in a third party client'        => ['claude-opus-5-5', 'Cursor', DungeonRouteAiProvider::Anthropic],
            'unrecognised model is other'          => ['llama-3.3-70b', 'Claude Code', DungeonRouteAiProvider::Other],
            'no model, first-party client'         => [null, 'Codex', DungeonRouteAiProvider::OpenAi],
            'blank model, first-party client'      => ['', 'claude.ai', DungeonRouteAiProvider::Anthropic],
            'no model, third party client'         => [null, 'Cursor', DungeonRouteAiProvider::Unknown],
            'nothing at all'                       => [null, null, DungeonRouteAiProvider::Unknown],
        ];
    }
}
