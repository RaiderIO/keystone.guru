<?php

namespace Tests\Fixtures\Traits;

use PHPUnit\Framework\Assert;

/**
 * An upstream that stalls: the kernel completes the connection from the listen backlog, but nothing ever answers it.
 */
trait StallsHttpConnections
{
    /** @var list<resource> Held open for the length of the test */
    private array $stalledServers = [];

    private function openStalledServer(): string
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        Assert::assertIsResource($server);
        $this->stalledServers[] = $server;

        return sprintf('http://%s/webhook', stream_socket_get_name($server, false));
    }

    private function countStalledConnections(): int
    {
        $count = 0;
        foreach ($this->stalledServers as $server) {
            while (@stream_socket_accept($server, 0) !== false) {
                $count++;
            }
        }

        return $count;
    }
}
