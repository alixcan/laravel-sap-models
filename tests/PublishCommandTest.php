<?php

use Illuminate\Support\Facades\File;

it('publishes only the category of a flag', function () {
    $this->artisan('sap:publish --administration')->assertSuccessful();

    expect(array_map(basename(...), File::directories($this->output)))->toBe(['Administration'])
        ->and(File::files($this->output.'/Administration'))->toHaveCount(307);
});

it('combines categories and tables', function () {
    $this->artisan('sap:publish --mrp --table=ocrd,OITM -t OCRD')->assertSuccessful();

    expect(File::allFiles($this->output))->toHaveCount(12)
        ->and($this->output.'/BusinessPartners/OCRD.php')->toBeFile()
        ->and($this->output.'/InventoryAndProduction/OITM.php')->toBeFile();
});

it('asks for everything without a selection', function () {
    $this->artisan('sap:publish')
        ->expectsQuestion('Which categories do you want to publish?', ['mrp'])
        ->expectsQuestion('Which database connection should the models use?', '@other')
        ->expectsQuestion('Name of the connection', 'erp')
        ->expectsConfirmation('Add a $fillable list to the models?', 'yes')
        ->expectsConfirmation('Add relationships between published tables?', 'no')
        ->expectsOutputToContain('[erp] is not defined')
        ->assertSuccessful();

    expect(source('MRP/MSN3'))
        ->toContain("\$connection = 'erp'", '$fillable')
        ->not->toContain('belongsTo');
});

it('fails without a selection or with an unknown table', function (string $arguments) {
    $this->artisan("sap:publish {$arguments}")->assertFailed();

    expect(File::exists($this->output))->toBeFalse();
})->with(['--no-interaction', '--mrp --table=NOPE']);

it('keeps existing models unless forced', function () {
    $this->artisan('sap:publish --table=OCRD')->assertSuccessful();
    File::put($this->output.'/BusinessPartners/OCRD.php', '<?php // mine');

    $this->artisan('sap:publish --table=OCRD')->expectsOutputToContain('left as they are')->assertSuccessful();
    expect(source('BusinessPartners/OCRD'))->toBe('<?php // mine');

    $this->artisan('sap:publish --table=OCRD --force')->assertSuccessful();
    expect(source('BusinessPartners/OCRD'))->toContain('class OCRD');
});

it('derives the namespace from a path inside app', function () {
    $this->artisan('sap:publish --table=OCRD --path=elsewhere')->assertFailed();

    try {
        $this->artisan('sap:publish --table=OCRD --path=app/Erp/SAP')->assertSuccessful();
        expect(File::get(app_path('Erp/SAP/BusinessPartners/OCRD.php')))->toContain('namespace App\Erp\SAP\BusinessPartners;');
    } finally {
        File::deleteDirectory(app_path('Erp'));
    }
});

it('only adds relations to published models', function () {
    $this->artisan('sap:publish --table=ORDR')->assertSuccessful();
    expect(source('MarketingDocuments/ORDR'))->not->toContain('belongsTo');

    // From here on OCRD exists on disk, RDR1 does not.
    $this->artisan('sap:publish --table=OCRD')->expectsOutputToContain('Publish them again')->assertSuccessful();
    $this->artisan('sap:publish --table=ORDR --force')->assertSuccessful();

    expect(source('MarketingDocuments/ORDR'))
        ->toContain('function ocrdByCardCode(): BelongsTo')
        ->not->toContain('rdr1Rows');
});

it('generates a working class and relations for every table', function () {
    $this->artisan('sap:publish --all --fillable')->assertSuccessful();

    $files = File::allFiles($this->output);
    $relations = 0;

    foreach ($files as $file) {
        $class = model(str_replace(['/', '.php'], ['\\', ''], str_replace('\\', '/', $file->getRelativePathname())));
        $model = new $class;

        if ($model->getConnectionName() !== 'sap' || array_diff($model->getFillable(), array_keys($model->getCasts()))) {
            $this->fail("{$class} is incomplete");
        }

        // Building a relation resolves the related class and its keys.
        foreach ((new ReflectionClass($class))->getMethods() as $method) {
            if ($method->getFileName() === $file->getRealPath()) {
                $model->{$method->getName()}()->getRelated();
                $relations++;
            }
        }
    }

    expect($files)->toHaveCount(2546)->and($relations)->toBe(12324 + 1547);
});
