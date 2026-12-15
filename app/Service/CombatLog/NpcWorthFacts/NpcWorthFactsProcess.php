<?php

namespace App\Service\CombatLog\NpcWorthFacts;

use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsReference;
use Illuminate\Support\Facades\Process;
use Throwable;

class NpcWorthFactsProcess implements NpcWorthFactsProcessInterface
{
    public function __construct(
        private readonly string $binaryPath,
        private readonly int    $timeoutSeconds,
    ) {
    }

    public function extract(string $filePath, NpcWorthFactsReference $reference, ?int $runKeyLevel, ?array $runAffixIds): NpcWorthFacts
    {
        if (!is_file($this->binaryPath) || !is_executable($this->binaryPath)) {
            throw new NpcWorthFactsProcessException(sprintf('ingest binary %s is missing or not executable', $this->binaryPath));
        }

        $referencePath = tempnam(sys_get_temp_dir(), 'npcworth-reference-');
        if ($referencePath === false) {
            throw new NpcWorthFactsProcessException('Unable to create the NpcWorth reference file');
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
                throw new NpcWorthFactsProcessException(sprintf('ingest facts exited with %d: %s', $result->exitCode(), self::failureCause($result->output(), $result->errorOutput())));
            }

            return NpcWorthFacts::fromJson($result->output());
        } catch (NpcWorthFactsProcessException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new NpcWorthFactsProcessException(sprintf('ingest facts gave no usable facts: %s', $exception->getMessage()), 0, $exception);
        } finally {
            unlink($referencePath);
        }
    }

    /**
     * The binary writes a failed file as an {"error": ...} line on stdout, and the same message on stderr.
     */
    private static function failureCause(string $output, string $errorOutput): string
    {
        $line = json_decode(strtok($output, "\n") ?: '', true);
        if (is_array($line) && is_string($line['error'] ?? null)) {
            return $line['error'];
        }

        return trim($errorOutput);
    }
}
