<?php

namespace App\Service\CombatLog\NpcWorthFacts;

use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsReference;
use Illuminate\Support\Facades\Process;
use JsonException;
use RuntimeException;

class NpcWorthFactsProcess implements NpcWorthFactsProcessInterface
{
    public function __construct(
        private readonly string $binaryPath,
        private readonly int    $timeoutSeconds,
    ) {
    }

    public function extract(string $filePath, NpcWorthFactsReference $reference, ?int $runKeyLevel, ?array $runAffixIds): NpcWorthFacts
    {
        $referencePath = tempnam(sys_get_temp_dir(), 'npcworth-reference-');
        if ($referencePath === false) {
            throw new RuntimeException('Unable to create the NpcWorth reference file');
        }

        try {
            file_put_contents($referencePath, $reference->toJson());

            $command = [$this->binaryPath, 'facts', $filePath, sprintf('--reference=%s', $referencePath)];
            if ($runKeyLevel !== null) {
                $command[] = sprintf('--key-level=%d', $runKeyLevel);
            }

            if ($runAffixIds !== null) {
                $command[] = sprintf('--affix-ids=%s', implode(',', $runAffixIds));
            }

            $result = Process::timeout($this->timeoutSeconds)->run($command);
            if (!$result->successful()) {
                throw new RuntimeException(sprintf('ingest facts exited with %d: %s', $result->exitCode(), trim($result->errorOutput())));
            }

            return NpcWorthFacts::fromJson($result->output());
        } catch (JsonException $exception) {
            throw new RuntimeException(sprintf('ingest facts wrote output that does not decode: %s', $exception->getMessage()), 0, $exception);
        } finally {
            unlink($referencePath);
        }
    }
}
