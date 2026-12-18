<?php

namespace Alixcan\SapModels\Commands;

use Alixcan\SapModels\Commands\Concerns\WritesModels;
use Alixcan\SapModels\Generation\ModelGenerator;
use Alixcan\SapModels\Generation\ModelOptions;
use Alixcan\SapModels\Generation\Stubs;
use Alixcan\SapModels\Udt\UdtSchemaReader;
use Alixcan\SapModels\Udt\UdtTable;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use RuntimeException;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

class MakeUdtCommand extends Command
{
    use WritesModels;

    protected $signature = 'sap:make-udt
        {table? : User-defined table, with or without the @}
        {--c|connection= : Database connection for the model}
        {--field=* : Fields to use instead of reading them from SAP, e.g. --field=U_Name,U_Rate:decimal}
        {--key= : Primary key, e.g. Code or DocEntry,LineId}
        {--path= : Output directory, relative to the project root}
        {--namespace= : Root namespace of the models}
        {--f|force : Overwrite an existing model}';

    protected $description = 'Create a writable Eloquent model for a SAP Business One user-defined table (@TABLE)';

    public function handle(UdtSchemaReader $reader, ModelGenerator $generator, Filesystem $files): int
    {
        try {
            $wizard = $this->argument('table') === null && $this->input->isInteractive();

            if ($this->argument('table') === null && ! $wizard) {
                throw new InvalidArgumentException('Pass the name of a user-defined table.');
            }

            $table = new UdtTable($wizard
                ? text('Which user-defined table?', placeholder: '@MY_TABLE', required: true)
                : $this->argument('table'));

            [$path, $namespace] = $this->destination();
            $stubs = Stubs::load(base_path('stubs/sap-models'), 'udt.stub');
            $file = "{$path}/UDT/{$table->className()}.php";

            if ($files->exists($file) && ! $this->option('force')
                && ! ($wizard && confirm("[{$file}] already exists. Overwrite it?", default: false))) {
                throw new InvalidArgumentException("[{$file}] already exists. Use --force to overwrite it.");
            }

            $connection = $this->option('connection') ?? ($wizard ? $this->chooseConnection(writable: true) : config('sap-models.connection'));
            $definition = $this->definition($reader, $table, $connection, $wizard);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $options = new ModelOptions($connection, $path, $namespace, fillable: true, relations: false, writable: true);

        $files->ensureDirectoryExists(dirname($file));
        $files->put($file, $generator->generate($definition, $options, $stubs, fn () => false));

        $this->components->info("Model [{$file}] created with ".count($definition['fillable']).' fillable fields.');
        $this->warnAboutConnection($connection, ' --writable');

        if ($this->refusesWrites($connection)) {
            $this->components->warn("The connection [{$connection}] refuses writes. Add one that can write with [php artisan sap:connection {$connection}_write --writable].");
        }

        if (array_intersect(['Object', 'DocEntry', 'LineId'], array_column($definition['fields'], 0))) {
            $this->components->warn('This table can belong to a user-defined object (UDO). SAP assigns its numbers and keeps its history itself, so write to it through the DI API or Service Layer.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(UdtSchemaReader $reader, UdtTable $table, string $connection, bool $wizard): array
    {
        $typed = $this->split(implode(',', $this->option('field')));
        $key = $this->split((string) $this->option('key'));

        if ($typed === [] && (! $wizard || $this->wantsToRead($connection))) {
            try {
                $fields = $reader->fields($connection, $table);

                return $table->definition($fields, $key ?: UdtTable::keyFrom(array_column($fields, 0)));
            } catch (InvalidArgumentException|RuntimeException $e) {
                if (! $wizard) {
                    throw new RuntimeException($e->getMessage().' Pass the fields yourself with --field.', previous: $e);
                }

                $this->components->warn($e->getMessage());
            }
        }

        if ($wizard && $typed === []) {
            $key = $key ?: $this->split(text('Primary key', default: 'Code', required: true, hint: 'Separate several columns with commas, e.g. DocEntry,LineId.'));
            $typed = $this->split(text(
                'Fields',
                placeholder: 'U_Name, U_Quantity:int, U_Rate:decimal, U_Date:date',
                hint: 'As in the database, with the U_ prefix. The key and Name are added for you.',
            ));
        }

        $key = $key ?: ['Code'];

        return $table->definition($table->fieldsFrom($typed, $key), $key);
    }

    private function wantsToRead(string $connection): bool
    {
        return config("database.connections.{$connection}") !== null && select(
            'Where should the fields come from?',
            ['read' => 'Read them from the SAP database', 'type' => 'I will type them'],
            default: 'read',
        ) === 'read';
    }

    /**
     * @return list<string>
     */
    private function split(string $list): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $list)), fn ($item) => $item !== ''));
    }
}
