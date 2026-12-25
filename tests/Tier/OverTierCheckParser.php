<?php

namespace Tests\Tier;

use PHPUnit\Metadata\Metadata;
use PHPUnit\Metadata\MetadataCollection;
use PHPUnit\Metadata\Parser\Parser;
use ReflectionClass;
use ReflectionMethod;
use Tests\Attributes\NeedsFullApplication;

/**
 * Puts the tests the over-tier check has nothing to say about in a group that its script excludes, so they do not run:
 * a test that ends or hangs PHP without the full application would take the whole check down.
 */
final readonly class OverTierCheckParser implements Parser
{
    public const string SKIPPED = 'over-tier-check-skips';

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

    public function forClassAndMethod(string $className, string $methodName): MetadataCollection
    {
        $metadata = $this->parser->forClassAndMethod($className, $methodName);
        if (!$this->undeclaredFullTests->contains($className) && !self::statesItsReason($className, $methodName)) {
            return $metadata;
        }

        return $metadata->mergeWith(MetadataCollection::fromArray([Metadata::groupOnClass(self::SKIPPED)]));
    }

    /**
     * @param class-string $className
     */
    private static function statesItsReason(string $className, string $methodName): bool
    {
        foreach ([new ReflectionMethod($className, $methodName), new ReflectionClass($className)] as $declaration) {
            foreach ($declaration->getAttributes(NeedsFullApplication::class) as $attribute) {
                if (trim($attribute->newInstance()->reason) !== '') {
                    return true;
                }
            }
        }

        return false;
    }
}
