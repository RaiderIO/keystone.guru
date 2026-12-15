<?php

namespace App\Service\CombatLog\NpcWorthFacts;

use App\Models\Dungeon;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsFileExtractor;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\NpcWorthFacts\Logging\NpcWorthSubprocessDataExtractorLoggingInterface;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * The NpcWorth extraction with the facts taken from the Rust `ingest facts` subprocess instead of from every line,
 * persisted the same way {@see \App\Service\CombatLog\DataExtractors\NpcWorthDataExtractor} does. When the
 * subprocess gives no usable facts, the PHP collector reads the file instead, so the file's other extractors and its
 * ParsedCombatLog marker never depend on the binary.
 */
class NpcWorthSubprocessDataExtractor implements DataExtractorInterface, FileDataExtractorInterface
{
    public function __construct(
        private readonly NpcWorthFactsProcessInterface                   $process,
        private readonly NpcWorthFactsReferenceFactory                   $referenceFactory,
        private readonly NpcWorthFactsPersister                          $persister,
        private readonly CombatLogAffixGroupResolver                     $affixGroupResolver,
        private readonly CombatLogServiceInterface                       $combatLogService,
        private readonly NpcWorthSubprocessDataExtractorLoggingInterface $log,
    ) {
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
    }

    public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
    {
    }

    public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
    {
        $extractedFilePath = $this->combatLogService->extractCombatLog($combatLogFilePath);

        try {
            $facts = $this->extractFacts($extractedFilePath ?? $combatLogFilePath, $combatLogFilePath, $runContext);
        } finally {
            if ($extractedFilePath !== null && file_exists($extractedFilePath)) {
                unlink($extractedFilePath);
            }
        }

        /** @var array<string, int|null> $affixGroupIds */
        $affixGroupIds = [];
        $this->persister->persist(
            $facts,
            $combatLogFilePath,
            function (int $dungeonId, ?array $affixIds) use (&$affixGroupIds): ?int {
                $key = sprintf('%d|%s', $dungeonId, $affixIds === null ? 'null' : implode(',', $affixIds));
                if (!array_key_exists($key, $affixGroupIds)) {
                    $dungeon             = Dungeon::query()->findOrFail($dungeonId);
                    $affixGroupIds[$key] = $this->affixGroupResolver->resolve($dungeon, $affixIds)?->id;
                }

                return $affixGroupIds[$key];
            },
        );
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
    }

    private function extractFacts(string $filePath, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): NpcWorthFacts
    {
        $reference   = $this->referenceFactory->create();
        $runKeyLevel = $runContext?->getKeyLevel();
        $runAffixIds = $runContext === null ? null : array_values(array_map(intval(...), $runContext->getAffixIds()));

        try {
            return $this->process->extract($filePath, $reference, $runKeyLevel, $runAffixIds);
        } catch (NpcWorthFactsProcessException $exception) {
            $this->log->extractFileSubprocessFailedFallingBack($combatLogFilePath, $exception->getMessage());

            return new NpcWorthFactsFileExtractor($reference)->extract($filePath, $runKeyLevel, $runAffixIds);
        }
    }
}
