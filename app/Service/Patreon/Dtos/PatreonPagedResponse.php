<?php

namespace App\Service\Patreon\Dtos;

/**
 * The result of walking every page of a paginated Patreon API response.
 */
class PatreonPagedResponse
{
    /**
     * @param array<string, mixed> $response      The merged JSON:API response - `data` and `included` hold every page's rows
     * @param int                  $pageCount     How many pages were requested, including the one that failed
     * @param int                  $rowCount      How many `data` rows were collected in total
     * @param bool                 $truncated     Whether pagination stopped before the last page
     * @param bool                 $requestFailed Whether it stopped because Patreon answered with an error status or with errors
     */
    public function __construct(
        public readonly array $response,
        public readonly int   $pageCount,
        public readonly int   $rowCount,
        public readonly bool  $truncated,
        public readonly bool  $requestFailed = false,
    ) {
    }

    public function hasErrors(): bool
    {
        return isset($this->response['errors']);
    }
}
