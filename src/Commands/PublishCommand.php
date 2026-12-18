<?php

namespace Alixcan\SapModels\Commands;

use Alixcan\SapModels\Commands\Concerns\WritesModels;
use Alixcan\SapModels\Generation\ModelGenerator;
use Alixcan\SapModels\Generation\ModelOptions;
use Alixcan\SapModels\Generation\SchemaRepository;
use Alixcan\SapModels\Generation\Stubs;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Symfony\Component\Console\Input\InputOption;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multiselect;

class PublishCommand extends Command
{
    use WritesModels;

    protected $name = 'sap:publish';

    protected $description = 'Publish Eloquent models for SAP Business One tables';

    public function __construct(
        private readonly SchemaRepository $schema,
        private readonly ModelGenerator $generator,
        private readonly Filesystem $files,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        foreach ($this->schema->categories() as $slug => $category) {
            $this->addOption($slug, null, InputOption::VALUE_NONE, "{$category['label']} (".count($category['tables']).' tables)');
        }

        $this->addOption('all', null, InputOption::VALUE_NONE, 'Every category');
        $this->addOption('table', 't', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Single tables, e.g. --table=OCRD,OITM');
        $this->addOption('connection', 'c', InputOption::VALUE_REQUIRED, 'Database connection for the models');
        $this->addOption('path', null, InputOption::VALUE_REQUIRED, 'Output directory, relative to the project root');
        $this->addOption('namespace', null, InputOption::VALUE_REQUIRED, 'Root namespace of the models');
        $this->addOption('fillable', null, InputOption::VALUE_NEGATABLE, 'Add a $fillable list');
        $this->addOption('relations', null, InputOption::VALUE_NEGATABLE, 'Add relationships between published tables');
        $this->addOption('writable', null, InputOption::VALUE_NONE, 'Leave out the read-only trait');
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Overwrite existing models');
    }

    public function handle(): int
    {
        try {
            $tables = $this->requestedTables();
            $wizard = $tables === [] && $this->input->isInteractive();

            if ($wizard) {
                $tables = $this->tablesIn(multiselect(
                    label: 'Which categories do you want to publish?',
                    options: array_map(
                        fn ($category) => "{$category['label']} (".count($category['tables']).')', $this->schema->categories()
                    ),
                    scroll: 12,
                    required: true,
                ));
            }

            if ($tables === []) {
                throw new InvalidArgumentException(
                    'Nothing selected. Pass --all, --table=... or a category: --'.implode(', --', array_keys($this->schema->categories())).'.'
                );
            }

            $options = $this->modelOptions($wizard);
            $stubs = Stubs::load(base_path('stubs/sap-models'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $existing = array_filter($tables, fn ($table) => $this->files->exists($this->generator->path($table, $options)));
        $overwrite = $this->option('force') || ($wizard && $existing !== [] && confirm(
            label: count($existing).' of these models already exist. Overwrite them?',
            default: false,
            hint: 'Your own changes in those files will be lost.',
        ));

        $this->publish($tables, $options, $stubs, $overwrite);

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function requestedTables(): array
    {
        $categories = array_keys($this->schema->categories());
        $tables = $this->tablesIn(
            $this->option('all') ? $categories : array_values(array_filter($categories, fn ($slug) => $this->option($slug)))
        );

        foreach ($this->option('table') as $list) {
            foreach (array_filter(array_map('trim', explode(',', strtoupper($list)))) as $table) {
                if ($this->schema->categoryOf($table) === null) {
                    throw new InvalidArgumentException("Unknown SAP table [{$table}].");
                }

                $tables[] = $table;
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * @param  array<string>  $slugs
     * @return list<string>
     */
    private function tablesIn(array $slugs): array
    {
        return array_merge(...array_map(fn ($slug) => $this->schema->categories()[$slug]['tables'], array_values($slugs)));
    }

    private function modelOptions(bool $wizard): ModelOptions
    {
        $connection = $this->option('connection') ?? ($wizard
            ? $this->chooseConnection()
            : config('sap-models.connection'));

        $fillable = $this->option('fillable') ?? ($wizard
            ? confirm('Add a $fillable list to the models?', default: config('sap-models.fillable'))
            : config('sap-models.fillable'));

        $relations = $this->option('relations') ?? ($wizard
            ? confirm('Add relationships between published tables?', default: config('sap-models.relations'))
            : config('sap-models.relations'));

        [$path, $namespace] = $this->destination();

        return new ModelOptions($connection, $path, $namespace, $fillable, $relations, $this->option('writable'));
    }

    /**
     * @param  list<string>  $tables
     */
    private function publish(array $tables, ModelOptions $options, Stubs $stubs, bool $overwrite): void
    {
        $selected = array_fill_keys($tables, true);
        $available = [];
        $isAvailable = function (string $table) use (&$available, $selected, $options) {
            return $available[$table] ??= isset($selected[$table])
                || $this->files->exists($this->generator->path($table, $options));
        };

        $written = $skipped = 0;

        foreach ($this->schema->definitions($tables) as $definition) {
            $path = $this->generator->path($definition['table'], $options);

            if (! $overwrite && $this->files->exists($path)) {
                $skipped++;

                continue;
            }

            $this->files->ensureDirectoryExists(dirname($path));
            $this->files->put($path, $this->generator->generate($definition, $options, $stubs, $isAvailable));
            $written++;
        }

        $this->components->info("{$written} models published to [{$options->path}].");

        if ($skipped > 0) {
            $this->components->warn("{$skipped} existing models were left as they are. Use --force to overwrite them.");
        }

        if ($options->relations && $written > 0 && $this->hasOtherModels($selected, $options)) {
            $this->components->info('Models published earlier do not point at the new ones yet. Publish them again with --force to add those relationships.');
        }

        if ($options->writable) {
            $this->components->warn('These models can write to the SAP database, if the connection has a write host.');
        }

        $this->warnAboutConnection($options->connection);
    }

    /**
     * @param  array<string, true>  $selected
     */
    private function hasOtherModels(array $selected, ModelOptions $options): bool
    {
        foreach ($this->schema->categories() as $category) {
            foreach ($category['tables'] as $table) {
                if (! isset($selected[$table]) && $this->files->exists($this->generator->path($table, $options))) {
                    return true;
                }
            }
        }

        return false;
    }
}
