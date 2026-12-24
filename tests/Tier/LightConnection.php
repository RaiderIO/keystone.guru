<?php

namespace Tests\Tier;

use Closure;
use Illuminate\Database\MySqlConnection;

/**
 * Has the real MySQL grammar, so a model can be instantiated, filled, cast and serialized and a query can be built,
 * but refuses to send anything.
 */
final class LightConnection extends MySqlConnection
{
    /**
     * @param string       $query
     * @param array<mixed> $bindings
     */
    #[\Override]
    protected function run($query, $bindings, Closure $callback): never
    {
        throw NeedsFullApplicationException::refuse(sprintf('the database (connection "%s", query: %s)', $this->getName(), $query));
    }
}
