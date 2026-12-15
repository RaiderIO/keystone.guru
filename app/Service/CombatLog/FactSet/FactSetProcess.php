<?php

namespace App\Service\CombatLog\FactSet;

use Illuminate\Support\Facades\Process;
use Throwable;

class FactSetProcess implements FactSetProcessInterface
{
    private bool $binaryMissingReported = false;

    public function __construct(
        private readonly string $binaryPath,
        private readonly int    $timeoutSeconds,
    ) {
    }

    public function extract(string $filePath, FactSetReference $reference, ?int $runKeyLevel, ?array $runAffixIds): FactSet
    {
        if (!is_file($this->binaryPath) || !is_executable($this->binaryPath)) {
            $alreadyReported             = $this->binaryMissingReported;
            $this->binaryMissingReported = true;

            throw new FactSetBinaryMissingException(sprintf('ingest binary %s is missing or not executable', $this->binaryPath), $alreadyReported);
        }

        $referencePath = tempnam(sys_get_temp_dir(), 'facts-reference-');
        if ($referencePath === false) {
            throw new FactSetProcessException('Unable to create the facts reference file');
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
                throw new FactSetProcessException(sprintf('ingest facts exited with %d: %s', $result->exitCode(), self::failureCause($result->output(), $result->errorOutput())));
            }

            return FactSet::fromJson($result->output());
        } catch (FactSetProcessException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new FactSetProcessException(sprintf('ingest facts gave no usable facts: %s', $exception->getMessage()), 0, $exception);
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
