<?php

namespace App\Service\RaiderIO\Exceptions;

use Exception;

class InvalidApiResponseException extends Exception
{
    public function __construct(
        string                   $message = '',
        private readonly string  $url = '',
        private readonly ?string $response = null,
        private readonly ?string $mismatch = null,
    ) {
        parent::__construct($message);
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    /**
     * Null when the answer is not an error page or error document, as it can then hold details of a character.
     */
    public function getResponse(): ?string
    {
        return $this->response;
    }

    public function getMismatch(): ?string
    {
        return $this->mismatch;
    }
}
