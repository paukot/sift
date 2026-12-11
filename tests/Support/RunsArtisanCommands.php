<?php

namespace Tests\Support;

use Illuminate\Testing\PendingCommand;

/**
 * Typed access to `$this->artisan()`, which static analysis sees as returning
 * either a pending command or an exit code.
 */
trait RunsArtisanCommands
{
    /**
     * @param  array<string, mixed>  $parameters
     */
    protected function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);

        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }
}
