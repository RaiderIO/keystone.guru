<?php

namespace Tests\Tier;

use PHPUnit\Metadata\Group;
use PHPUnit\Metadata\Metadata;
use PHPUnit\Metadata\MetadataCollection;
use PHPUnit\Metadata\Parser\Parser;

/**
 * Reads a listed test that declares no tier as if its class had #[Group(Tier::FULL)].
 */
final readonly class UndeclaredFullTestsParser implements Parser
{
    public function __construct(
        private Parser              $parser,
        private UndeclaredFullTests $undeclaredFullTests,
    ) {
    }

    public function forClass(string $className): MetadataCollection
    {
        return $this->parser->forClass($className);
    }

    public function forMethod(string $className, string $methodName): MetadataCollection
    {
        return $this->parser->forMethod($className, $methodName);
    }

    /**
     * The one PHPUnit reads the groups of a test from.
     */
    public function forClassAndMethod(string $className, string $methodName): MetadataCollection
    {
        $metadata = $this->parser->forClassAndMethod($className, $methodName);
        if (!$this->undeclaredFullTests->contains($className)) {
            return $metadata;
        }

        foreach ($metadata->isGroup() as $group) {
            if ($group instanceof Group && in_array($group->groupName(), [Tier::FULL, Tier::LIGHT], true)) {
                return $metadata;
            }
        }

        return $metadata->mergeWith(MetadataCollection::fromArray([Metadata::groupOnClass(Tier::FULL)]));
    }
}
