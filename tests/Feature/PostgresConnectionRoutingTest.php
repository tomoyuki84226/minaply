<?php

namespace Tests\Feature;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

class PostgresConnectionRoutingTest extends TestCase
{
    public function test_postgres_connections_are_split_between_pgbouncer_and_direct(): void
    {
        $pooled = config('database.connections.pgsql');
        $direct = config('database.connections.pgsql_direct');

        $this->assertSame($pooled['host'], $direct['host']);
        $this->assertSame($pooled['database'], $direct['database']);
        $this->assertTrue($pooled['options'][\PDO::ATTR_PERSISTENT]);
        $this->assertArrayNotHasKey(\PDO::ATTR_EMULATE_PREPARES, $pooled['options']);
        $this->assertArrayNotHasKey('options', $direct);
    }

    public function test_transaction_helpers_use_the_configured_connections(): void
    {
        config()->set('database.transaction_connection', 'sqlite');
        config()->set('database.direct_connection', 'sqlite');

        $this->assertSame('sqlite', db_transaction(fn (string $connection): string => $connection));
        $this->assertSame('sqlite', db_direct_transaction(fn (string $connection): string => $connection));
    }

    public function test_migration_commands_use_the_direct_postgres_connection(): void
    {
        config()->set('database.default', 'pgsql');
        DB::setDefaultConnection('pgsql');

        $input = new ArrayInput([], new InputDefinition([
            new InputOption('database', null, InputOption::VALUE_OPTIONAL),
        ]));

        Event::dispatch(new CommandStarting('migrate', $input, new NullOutput));

        $this->assertSame('pgsql_direct', DB::getDefaultConnection());
        $this->assertSame('pgsql_direct', $input->getOption('database'));
    }

    public function test_unrelated_commands_keep_the_pgbouncer_connection(): void
    {
        config()->set('database.default', 'pgsql');
        DB::setDefaultConnection('pgsql');

        $input = new ArrayInput([]);

        Event::dispatch(new CommandStarting('about', $input, new NullOutput));

        $this->assertSame('pgsql', DB::getDefaultConnection());
    }
}
