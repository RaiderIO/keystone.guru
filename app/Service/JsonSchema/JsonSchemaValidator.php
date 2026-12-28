<?php

namespace App\Service\JsonSchema;

use App\Service\JsonSchema\Exceptions\JsonSchemaUnavailableException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\Validator;
use Throwable;

/**
 * Validates data against the JSON Schemas that are checked in. The loaded schemas are immutable, so one copy per
 * process serves every request and job.
 *
 * opis accepts an integral float (`5.0`) as an `integer`, unlike `is_int()`.
 */
final class JsonSchemaValidator
{
    private static ?Validator $validator = null;

    /** @var array<string, Schema> by path */
    private static array $schemas = [];

    /**
     * @param mixed  $data       as json_decode() gives it with objects, not associative arrays
     * @param string $schemaPath the file of the schema
     * @param string $dataPath   where the data is in the answer it comes from, such as `/runs/0`
     *
     * @return string|null the first mismatch: where it is and what is wrong, never the value. Null when the data matches.
     *
     * @throws JsonSchemaUnavailableException when the schema itself cannot be loaded
     */
    public static function findMismatch(mixed $data, string $schemaPath, string $dataPath = ''): ?string
    {
        $error = self::validator()->validate($data, self::$schemas[$schemaPath] ??= self::load($schemaPath))->error();
        if ($error === null) {
            return null;
        }

        $error = self::innermost($error);

        return sprintf(
            'at %s/%s (%s): %s',
            $dataPath,
            implode('/', $error->data()->fullPath()),
            $error->keyword(),
            new ErrorFormatter()->formatErrorMessage($error),
        );
    }

    private static function validator(): Validator
    {
        return self::$validator ??= new Validator();
    }

    /**
     * @throws JsonSchemaUnavailableException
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

        throw new JsonSchemaUnavailableException(sprintf('JSON Schema %s is missing, unreadable or invalid', $path));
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
