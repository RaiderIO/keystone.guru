<?php

namespace Tests\Tier;

use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;

final class LightConnectionFactory extends ConnectionFactory
{
    /**
     * @param array<string, mixed> $config
     * @param string|null          $name
     */
    #[\Override]
    public function make(array $config, $name = null): Connection
    {
        // Asked for by a transaction and by raw PDO access, which do not go through LightConnection::run()
        $pdo = static fn(): never => throw NeedsFullApplicationException::refuse(sprintf('the database (connection "%s")', $name));

        return new LightConnection($pdo, $config['database'] ?? '', $config['prefix'] ?? '', [...$config, 'name' => $name]);
    }
}
