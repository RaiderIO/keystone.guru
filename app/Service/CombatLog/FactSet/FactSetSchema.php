<?php

namespace App\Service\CombatLog\FactSet;

use App\Service\JsonSchema\Exceptions\JsonSchemaUnavailableException;
use App\Service\JsonSchema\JsonSchemaValidator;
use JsonException;
use UnexpectedValueException;

/**
 * The JSON Schemas of the FactSet and of the facts reference, generated from the Rust `ingest` types and committed
 * under `rust/ingest/schema/` (its `schema_test` keeps them current). Every shape check of the FactSet and the
 * reference is here; what a schema cannot express stays in the `fromArray()` that maps the validated data.
 *
 * A schema that cannot be loaded fails every file the same way, so only its first failure per process is reported.
 *
 * opis accepts an integral float (`5.0`) as an `integer`, unlike `is_int()`; Rust never writes one for an `i64`.
 */
final class FactSetSchema
{
    public const string FACT_SET = 'factset.schema.json';

    public const string REFERENCE = 'reference.schema.json';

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
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $path = sprintf('%s/%s', rtrim((string)config('keystoneguru.combat_log_facts_subprocess.schema_path'), '/'), $name);

        try {
            $mismatch = JsonSchemaValidator::findMismatch($data, $path);
        } catch (JsonSchemaUnavailableException $exception) {
            $alreadyReported                  = isset(self::$unavailableReported[$path]);
            self::$unavailableReported[$path] = true;

            throw new FactSetSchemaUnavailableException($exception->getMessage(), $alreadyReported);
        }

        if ($mismatch !== null) {
            throw new UnexpectedValueException(sprintf(
                '%s does not match %s %s',
                $name === self::FACT_SET ? 'The FactSet' : 'The reference',
                $name,
                $mismatch,
            ));
        }
    }
}
