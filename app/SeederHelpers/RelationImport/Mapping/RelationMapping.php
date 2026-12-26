<?php

namespace App\SeederHelpers\RelationImport\Mapping;

use App\SeederHelpers\RelationImport\Conditionals\ConditionalInterface;
use App\SeederHelpers\RelationImport\Parsers\Attribute\AttributeParserInterface;
use App\SeederHelpers\RelationImport\Parsers\Relation\RelationParserInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Class RelationMapping
 *
 * @author Wouter
 *
 * @since 25/04/2021
 */
abstract class RelationMapping
{
    /** @var Collection<int, ConditionalInterface> */
    private Collection $conditionals;

    /** @var Collection<int, AttributeParserInterface> */
    private Collection $attributeParsers;

    /** @var Collection<int, RelationParserInterface> */
    private Collection $preSaveRelationParsers;

    /** @var Collection<int, RelationParserInterface> */
    private Collection $postSaveRelationParsers;

    /**
     * RelationMapping constructor.
     *
     * @param class-string<Model> $class
     */
    public function __construct(
        private readonly string $fileName,
        private readonly string $class,
        private readonly bool   $persistent = false,
    ) {
        $this->conditionals            = collect();
        $this->attributeParsers        = collect();
        $this->preSaveRelationParsers  = collect();
        $this->postSaveRelationParsers = collect();
    }

    /**
     * @return Collection<int, ConditionalInterface>
     */
    public function getConditionals(): Collection
    {
        return $this->conditionals;
    }

    /**
     * @template TConditional of ConditionalInterface
     * @param  Collection<int, TConditional> $conditionals
     * @return $this
     */
    protected function setConditionals(Collection $conditionals): self
    {
        /** @var Collection<int, ConditionalInterface> $conditionals */
        $this->conditionals = $conditionals;

        return $this;
    }

    /**
     * @return Collection<int, AttributeParserInterface>
     */
    public function getAttributeParsers(): Collection
    {
        return $this->attributeParsers;
    }

    /**
     * @template TAttributeParser of AttributeParserInterface
     * @param Collection<int, TAttributeParser> $attributeParsers
     */
    public function setAttributeParsers(Collection $attributeParsers): RelationMapping
    {
        /** @var Collection<int, AttributeParserInterface> $attributeParsers */
        $this->attributeParsers = $attributeParsers;

        return $this;
    }

    /**
     * @return Collection<int, RelationParserInterface>
     */
    public function getPreSaveRelationParsers(): Collection
    {
        return $this->preSaveRelationParsers;
    }

    /**
     * @template TRelationParser of RelationParserInterface
     * @param  Collection<int, TRelationParser> $preSaveRelationParsers
     * @return $this
     */
    protected function setPreSaveRelationParsers(Collection $preSaveRelationParsers): self
    {
        /** @var Collection<int, RelationParserInterface> $preSaveRelationParsers */
        $this->preSaveRelationParsers = $preSaveRelationParsers;

        return $this;
    }

    /**
     * @return Collection<int, RelationParserInterface>
     */
    public function getPostSaveRelationParsers(): Collection
    {
        return $this->postSaveRelationParsers;
    }

    /**
     * @template TRelationParser of RelationParserInterface
     * @param  Collection<int, TRelationParser> $postSaveRelationParsers
     * @return $this
     */
    protected function setPostSaveRelationParsers(Collection $postSaveRelationParsers): self
    {
        /** @var Collection<int, RelationParserInterface> $postSaveRelationParsers */
        $this->postSaveRelationParsers = $postSaveRelationParsers;

        return $this;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    /**
     * @return class-string<Model>
     */
    public function getClass(): string
    {
        return $this->class;
    }

    public function isPersistent(): bool
    {
        return $this->persistent;
    }

    /**
     * Columns that keep the live table's value where a choice made there is later than the one in the file: the column
     * holding when the choice was made (null for none), with the columns that hold the choice.
     *
     * @return array<string, array<int, string>>
     */
    public function getPreservedChoices(): array
    {
        return [];
    }

    /**
     * Columns whose values should be copied from the live table into the temp table before the swap,
     * so that combat-log-derived data survives a re-seed.
     *
     * @return string[]
     */
    public function getPreservedColumns(): array
    {
        return [];
    }
}
