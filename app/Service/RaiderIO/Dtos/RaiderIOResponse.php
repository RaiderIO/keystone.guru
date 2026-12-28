<?php

namespace App\Service\RaiderIO\Dtos;

use App\Service\RaiderIO\Enums\RaiderIOResponseSchema;
use stdClass;

/**
 * The body of an answer of Raider.IO, validated against its schema.
 */
readonly class RaiderIOResponse
{
    /**
     * @param stdClass    $document Empty when the body is not a JSON object
     * @param string|null $mismatch The first place where the body is not what we know, null when it can be used
     */
    private function __construct(
        private string  $body,
        public stdClass $document,
        public ?string  $mismatch,
    ) {
    }

    public static function fromBody(string $body, RaiderIOResponseSchema $schema): self
    {
        $document = json_decode($body);

        return new self(
            $body,
            $document instanceof stdClass ? $document : new stdClass(),
            json_last_error() === JSON_ERROR_NONE ? $schema->findMismatch($document) : 'not JSON',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return (array)json_decode($this->body, true);
    }

    /**
     * An error page or error document. Null for any other answer: that can hold details of a character.
     */
    public function getErrorBody(): ?string
    {
        return isset($this->document->statusCode) || preg_match('/^\s*[{\[]/', $this->body) !== 1 ? $this->body : null;
    }
}
