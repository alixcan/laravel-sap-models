<?php

namespace Alixcan\SapModels\Commands;

use Alixcan\SapModels\Connection\DatabaseConfigFile;
use Alixcan\SapModels\Connection\EnvFile;
use Alixcan\SapModels\Database\SapSqlServerGrammar;
use Illuminate\Console\Command;
use Illuminate\Support\Env;
use InvalidArgumentException;
use RuntimeException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

class ConnectionCommand extends Command
{
    private const ENCRYPTION = [
        'trust' => ['label' => 'Encrypted, accept a self-signed certificate', 'encrypt' => 'yes', 'trust' => '1'],
        'verify' => ['label' => 'Encrypted, verify the certificate', 'encrypt' => 'yes', 'trust' => '0'],
        'none' => ['label' => 'Not encrypted, for servers that fail with the options above', 'encrypt' => 'no', 'trust' => '1'],
    ];

    protected $signature = 'sap:connection
        {name=sap : Name of the connection}
        {--host= : Server name or address}
        {--port= : Port, 1433 by default}
        {--database= : Company database}
        {--username= : Database user}
        {--encryption= : trust, verify or none}
        {--writable : Allow writes, for user-defined tables}';

    protected $description = 'Add a SAP Business One connection, read-only by default, to config/database.php and .env';

    public function handle(): int
    {
        $name = $this->argument('name');
        $config = new DatabaseConfigFile($this->laravel->configPath('database.php'));

        try {
            if (! preg_match('/^[A-Za-z]\w*$/', $name)) {
                throw new InvalidArgumentException("Invalid connection name [{$name}]. Use letters, digits and underscores.");
            }

            if (config("database.connections.{$name}") !== null || $config->has($name)) {
                throw new InvalidArgumentException("The connection [{$name}] already exists in config/database.php.");
            }

            $prefix = strtoupper($name).'_DB_';
            $variables = $this->variables($prefix);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $entry = $this->entry($name, $prefix);

        try {
            $config->add($entry);
            $this->components->info("Connection [{$name}] added to config/database.php.");
        } catch (RuntimeException $e) {
            $this->components->warn($e->getMessage().' Add this connection yourself:');
            $this->line($entry);
        }

        $this->writeVariables($variables, $prefix);

        // Lets a calling command use the connection in this process.
        config()->set("database.connections.{$name}", $this->connection($variables, $prefix));

        if ($this->laravel->configurationIsCached()) {
            $this->components->warn('The configuration is cached. Run [php artisan config:clear] to use the connection.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function variables(string $prefix): array
    {
        $variables = [
            $prefix.'HOST' => $this->value('host', 'Server name or address', Env::get($prefix.'HOST')),
            $prefix.'PORT' => $this->value('port', 'Port', Env::get($prefix.'PORT', '1433'), required: false),
            $prefix.'DATABASE' => $this->value('database', 'Company database', Env::get($prefix.'DATABASE')),
            $prefix.'USERNAME' => $this->value('username', 'Database user', Env::get($prefix.'USERNAME'), $this->option('writable') ? 'Preferably one that can only write to the @ tables.' : 'Preferably one that can only read.'),
        ];

        if (! preg_match('/^\d*$/', $variables[$prefix.'PORT'])) {
            throw new InvalidArgumentException('The port must be a number.');
        }

        // Not an option: it would end up in the shell history.
        $known = (string) Env::get($prefix.'PASSWORD');
        $password = $this->input->isInteractive()
            ? password('Password', hint: $known === '' ? '' : 'Leave empty to keep the one in .env.') : '';
        $variables[$prefix.'PASSWORD'] = $password === '' ? $known : $password;

        $encryption = $this->option('encryption') ?? ($this->input->isInteractive()
            ? select('Encryption', array_map(fn ($choice) => $choice['label'], self::ENCRYPTION), default: 'trust')
            : 'trust');

        if (! isset(self::ENCRYPTION[$encryption])) {
            throw new InvalidArgumentException('The encryption must be one of: '.implode(', ', array_keys(self::ENCRYPTION)).'.');
        }

        return $variables + [
            $prefix.'ENCRYPT' => self::ENCRYPTION[$encryption]['encrypt'],
            $prefix.'TRUST_SERVER_CERTIFICATE' => self::ENCRYPTION[$encryption]['trust'],
        ];
    }

    private function value(string $option, string $label, mixed $default, string $hint = '', bool $required = true): string
    {
        $value = $this->option($option) ?? ($this->input->isInteractive()
            ? text($label, default: (string) $default, required: $required, hint: $hint)
            : $default);

        if ($required && ($value === null || $value === '')) {
            throw new InvalidArgumentException("Pass --{$option}.");
        }

        return (string) $value;
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function writeVariables(array $variables, string $prefix): void
    {
        $env = new EnvFile($this->laravel->environmentFilePath());

        if ($env->exists()) {
            $env->set($variables);
            $this->components->info("Settings saved to .env as {$prefix}*.");
        } else {
            $this->components->warn('There is no .env file. Set these variables: '.implode(', ', array_keys($variables)).'.');
        }

        if ($variables[$prefix.'PASSWORD'] === '') {
            $this->components->warn("The password is empty. Set {$prefix}PASSWORD in .env.");
        }
    }

    /**
     * The evaluated form of entry().
     *
     * @param  array<string, string>  $variables
     * @return array<string, mixed>
     */
    private function connection(array $variables, string $prefix): array
    {
        $hosts = $this->option('writable')
            ? ['host' => $variables[$prefix.'HOST']]
            : ['read' => ['host' => [$variables[$prefix.'HOST']]], 'write' => ['host' => []]];

        return ['driver' => 'sqlsrv'] + $hosts + [
            'port' => $variables[$prefix.'PORT'],
            'database' => $variables[$prefix.'DATABASE'],
            'username' => $variables[$prefix.'USERNAME'],
            'password' => $variables[$prefix.'PASSWORD'],
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'date_format' => SapSqlServerGrammar::DATE_FORMAT,
            'encrypt' => $variables[$prefix.'ENCRYPT'],
            'trust_server_certificate' => $variables[$prefix.'TRUST_SERVER_CERTIFICATE'],
        ];
    }

    private function entry(string $name, string $prefix): string
    {
        $hosts = $this->option('writable') ? <<<PHP
                    'host' => env('{$prefix}HOST', 'localhost'),
        PHP : <<<PHP
                    'read' => [
                        'host' => [env('{$prefix}HOST', 'localhost')],
                    ],
                    // No host, so Laravel refuses every write. Models that write need a connection with one.
                    'write' => [
                        'host' => [],
                    ],
        PHP;

        $dateFormat = SapSqlServerGrammar::DATE_FORMAT;

        return <<<PHP
                '{$name}' => [
                    'driver' => 'sqlsrv',
        {$hosts}
                    'port' => env('{$prefix}PORT', '1433'),
                    'database' => env('{$prefix}DATABASE'),
                    'username' => env('{$prefix}USERNAME'),
                    'password' => env('{$prefix}PASSWORD', ''),
                    'charset' => 'utf8',
                    'prefix' => '',
                    'prefix_indexes' => true,
                    // Read the same way in every login language, unlike Laravel's Y-m-d.
                    'date_format' => '{$dateFormat}',
                    'encrypt' => env('{$prefix}ENCRYPT', 'yes'),
                    'trust_server_certificate' => env('{$prefix}TRUST_SERVER_CERTIFICATE', '1'),
                ],
        PHP;
    }
}
