<?php

namespace Alixcan\SapModels\Tests;

use Alixcan\SapModels\SapModelsServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    /** Where this test publishes its models. */
    public string $output;

    protected function getPackageProviders($app)
    {
        return [
            SapModelsServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        // A namespace per test, because PHP cannot unload the generated classes.
        $id = 'T'.bin2hex(random_bytes(6));
        $this->output = sys_get_temp_dir()."/sap-models-{$id}";

        config()->set('database.connections.sap', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        config()->set('sap-models.path', $this->output);
        config()->set('sap-models.namespace', "Generated\\{$id}");

        spl_autoload_register(function (string $class) use ($id) {
            if (str_starts_with($class, "Generated\\{$id}\\")) {
                $file = $this->output.'/'.str_replace('\\', '/', substr($class, strlen("Generated\\{$id}\\"))).'.php';

                if (is_file($file)) {
                    require $file;
                }
            }
        });
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->output);

        parent::tearDown();
    }
}
