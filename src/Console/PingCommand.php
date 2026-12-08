<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Console;

use Beziworld\PocztaPolska\Exceptions\PocztaPolskaException;
use Beziworld\PocztaPolska\PocztaPolskaManager;
use Illuminate\Console\Command;

/**
 * Verifies the e-Nadawca credentials of a connection with the read-only "hello" operation.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'poczta-polska:ping
        {--connection= : Configured connection (default connection when omitted)}';

    /** @var string */
    protected $description = 'Check the Poczta Polska e-Nadawca credentials and connection with a read-only request';

    public function handle(PocztaPolskaManager $manager): int
    {
        $name = $this->option('connection');
        $name = is_string($name) && $name !== '' ? $name : $manager->getDefaultConnection();

        try {
            $client = $manager->connection($name);
            $answer = $client->hello('ping');
        } catch (PocztaPolskaException $exception) {
            $this->components->error(sprintf('%s: %s', $name, $exception->getMessage()));

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Connected to e-Nadawca as connection "%s" (%s): the service answered "%s".',
            $name,
            $client->config()->sandbox ? 'sandbox' : 'production',
            $answer,
        ));

        return self::SUCCESS;
    }
}
