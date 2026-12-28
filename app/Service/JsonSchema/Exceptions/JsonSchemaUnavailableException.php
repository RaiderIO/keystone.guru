<?php

namespace App\Service\JsonSchema\Exceptions;

use RuntimeException;

/**
 * A checked-in JSON Schema cannot be loaded, so nothing can be said about the data.
 */
class JsonSchemaUnavailableException extends RuntimeException
{
}
