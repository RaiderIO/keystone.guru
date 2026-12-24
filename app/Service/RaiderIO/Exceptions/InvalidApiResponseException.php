<?php

namespace App\Service\RaiderIO\Exceptions;

use Exception;

class InvalidApiResponseException extends Exception
{
    public function __construct(
        string                  $message = '',
        private readonly string $url = '',
        private readonly string $response = '',
    ) {
        parent::__construct($message);
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getResponse(): string
    {
        return $this->response;
    }
}
