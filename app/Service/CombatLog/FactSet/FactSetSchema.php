<?php

namespace App\Service\CombatLog\FactSet;

use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\Validator;
use UnexpectedValueException;

/**
 * The JSON Schemas of the FactSet and of the facts reference, generated from the Rust `ingest` types and committed
 * under `rust/ingest/schema/` (its `schema_test` keeps them current). Every shape check of the FactSet and the
 * reference is here; what a schema cannot express stays in the `fromArray()` that maps the validated data.
 *
 * The loaded schemas are immutable, so one copy per process serves every request and job.
 */
final class FactSetSchema
{
    public const string FACT_SET = 'factset.schema.json';

    public const string REFERENCE = 'reference.schema.json';

    private static ?Validator $validator = null;

    /** @var array<string, Schema> */
    private static array $schemas = [];

    /**
     * @param string $json the JSON to validate
     * @param string $name {@see self::FACT_SET} or {@see self::REFERENCE}
     *
     * @throws JsonException            when the JSON does not decode
     * @throws UnexpectedValueException when it does not match the schema, naming the first mismatch
     */
    public static function validate(string $json, string $name): void
    {
        $data   = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $result = self::validator()->validate($data, self::schema($name));

        $error = $result->error();
        if ($error === null) {
            return;
        }

        $error = self::innermost($error);

        throw new UnexpectedValueException(sprintf(
            '%s does not match %s at /%s (%s): %s',
            $name === self::FACT_SET ? 'The FactSet' : 'The reference',
            $name,
            implode('/', $error->data()->fullPath()),
            $error->keyword(),
            new ErrorFormatter()->formatErrorMessage($error),
        ));
    }

    private static function validator(): Validator
    {
        return self::$validator ??= new Validator();
    }

    /**
     * @throws JsonException
     */
    private static function schema(string $name): Schema
    {
        if (!isset(self::$schemas[$name])) {
            $schema = json_decode((string)file_get_contents(base_path(sprintf('rust/ingest/schema/%s', $name))), false, 512, JSON_THROW_ON_ERROR);
            if (!is_object($schema)) {
                throw new UnexpectedValueException(sprintf('Schema %s is not an object', $name));
            }

            self::$schemas[$name] = self::validator()->loader()->loadObjectSchema($schema);
        }

        return self::$schemas[$name];
    }

    /**
     * The first error at the deepest point of the data, where the cause is rather than where it surfaced. A `oneOf`
     * stops there: its first branch's error would name a variant the data was never meant to be.
     */
    private static function innermost(ValidationError $error): ValidationError
    {
        while ($error->subErrors() !== [] && $error->keyword() !== 'oneOf') {
            $error = $error->subErrors()[0];
        }

        return $error;
    }
}
