<?php

namespace App\Service\CombatLog\FactSet;

use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\Validator;
use Throwable;
use UnexpectedValueException;

/**
 * The JSON Schemas of the FactSet and of the facts reference, generated from the Rust `ingest` types and committed
 * under `rust/ingest/schema/` (its `schema_test` keeps them current). Every shape check of the FactSet and the
 * reference is here; what a schema cannot express stays in the `fromArray()` that maps the validated data.
 *
 * The loaded schemas are immutable, so one copy per process serves every request and job. A schema that cannot be
 * loaded fails every file the same way, so only its first failure per process is reported.
 *
 * opis accepts an integral float (`5.0`) as an `integer`, unlike `is_int()`; Rust never writes one for an `i64`.
 */
final class FactSetSchema
{
    public const string FACT_SET = 'factset.schema.json';

    public const string REFERENCE = 'reference.schema.json';

    private static ?Validator $validator = null;

    /** @var array<string, Schema> by path */
    private static array $schemas = [];

    /** @var array<string, true> the paths whose failure to load was reported */
    private static array $unavailableReported = [];

    /**
     * @param string $json the JSON to validate
     * @param string $name {@see self::FACT_SET} or {@see self::REFERENCE}
     *
     * @throws JsonException                     when the JSON does not decode
     * @throws UnexpectedValueException          when it does not match the schema, naming the first mismatch
     * @throws FactSetSchemaUnavailableException when the schema itself cannot be loaded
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
     * @throws FactSetSchemaUnavailableException
     */
    private static function schema(string $name): Schema
    {
        $path = sprintf('%s/%s', rtrim((string)config('keystoneguru.combat_log_facts_subprocess.schema_path'), '/'), $name);

        return self::$schemas[$path] ??= self::load($path);
    }

    /**
     * @throws FactSetSchemaUnavailableException
     */
    private static function load(string $path): Schema
    {
        $contents = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        $schema   = $contents === false ? null : json_decode($contents, false);

        try {
            if (is_object($schema)) {
                return self::validator()->loader()->loadObjectSchema($schema);
            }
        } catch (Throwable) {
            // Reported below, as for a missing file
        }

        $alreadyReported                  = isset(self::$unavailableReported[$path]);
        self::$unavailableReported[$path] = true;

        throw new FactSetSchemaUnavailableException(sprintf('JSON Schema %s is missing, unreadable or invalid', $path), $alreadyReported);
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
