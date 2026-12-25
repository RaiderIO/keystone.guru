<?php

namespace App\SeederHelpers\RelationImport\Parsers\Attribute;

/**
 * Fills in the attributes the export leaves out when they hold their default: rows are inserted in bulk, so each needs
 * the same columns.
 */
class DefaultAttributeParser implements AttributeParserInterface
{
    /**
     * @param array<string, mixed> $defaults
     */
    public function __construct(
        private readonly array $defaults,
    ) {
    }

    public function canParseModel(string $modelClassName): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed> $modelData
     * @return array<string, mixed>
     */
    public function parseAttribute(string $modelClassName, array $modelData, string $name, mixed $value): array
    {
        return $modelData + $this->defaults;
    }
}
