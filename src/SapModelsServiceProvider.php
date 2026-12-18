<?php

namespace Alixcan\SapModels;

use Alixcan\SapModels\Commands\ConnectionCommand;
use Alixcan\SapModels\Commands\MakeUdtCommand;
use Alixcan\SapModels\Commands\PublishCommand;
use Alixcan\SapModels\Database\SapSqlServerGrammar;
use Alixcan\SapModels\Generation\SchemaRepository;
use Alixcan\SapModels\Generation\Stubs;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class SapModelsServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-sap-models')
            ->hasConfigFile()
            ->hasConsoleCommands(ConnectionCommand::class, MakeUdtCommand::class, PublishCommand::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(
            SchemaRepository::class, fn () => new SchemaRepository(dirname(__DIR__).'/resources/schema')
        );
    }

    public function packageBooted(): void
    {
        // Only connections that ask for it, so the application's other SQL Servers keep Laravel's format.
        Event::listen(function (ConnectionEstablished $event) {
            $connection = $event->connection;

            if ($connection->getDriverName() === 'sqlsrv' && $connection->getConfig('date_format') !== null) {
                $connection->setQueryGrammar(new SapSqlServerGrammar($connection));
            }
        });

        $this->publishes([Stubs::path() => base_path('stubs/sap-models')], 'sap-models-stubs');
    }
}
