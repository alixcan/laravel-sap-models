<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->stubs = base_path('stubs/sap-models');
    $this->artisan('vendor:publish --tag=sap-models-stubs')->assertSuccessful();
});

afterEach(fn () => File::deleteDirectory($this->stubs));

function editStub(string $file, string $search, string $replace): void
{
    $path = test()->stubs."/{$file}";
    expect(File::get($path))->toContain($search);
    File::put($path, str_replace($search, $replace, File::get($path)));
}

it('uses the published stubs', function () {
    editStub('model.stub', "<?php\n", "<?php\n\ndeclare(strict_types=1);\n");
    editStub('model.stub', 'extends Model', 'extends \App\Models\SapModel');
    editStub('relation.stub', '    public', "    /** Generated */\n    public");

    $this->artisan('sap:publish --table=OCRD,ORDR')->assertSuccessful();

    expect(source('MarketingDocuments/ORDR'))
        ->toContain('declare(strict_types=1);', 'class ORDR extends \App\Models\SapModel', "/** Generated */\n    public function ocrdByCardCode", 'use ReadOnlyModel;')
        ->not->toContain('use Illuminate\Database\Eloquent\Model;', '{{');
});

it('falls back to the package for a stub that is not published', function () {
    File::delete($this->stubs.'/relation.stub');

    $this->artisan('sap:publish --table=OCRD,ORDR')->assertSuccessful();

    expect(source('MarketingDocuments/ORDR'))->toContain('function ocrdByCardCode(): BelongsTo');
});

it('accepts Windows line endings and tight placeholders', function () {
    $this->artisan('sap:publish --table=OCRD')->assertSuccessful();
    $expected = source('BusinessPartners/OCRD');

    $stub = File::get($this->stubs.'/model.stub');
    File::put($this->stubs.'/model.stub', str_replace(['{{ ', ' }}', "\n"], ['{{', '}}', "\r\n"], $stub));
    $this->artisan('sap:publish --table=OCRD --force')->assertSuccessful();

    expect(source('BusinessPartners/OCRD'))->toBe($expected);
});

it('writes nothing when a stub is invalid', function (string $search, string $replace, string $message) {
    editStub('model.stub', $search, $replace);

    $this->artisan('sap:publish --table=OCRD')->expectsOutputToContain($message)->assertFailed();

    expect(File::exists($this->output))->toBeFalse();
})->with([
    'read-only trait removed' => ["{{ traits }}\n", '', '{{ traits }}'],
    'read-only trait commented out' => ['{{ traits }}', '// {{ traits }}', '{{ traits }}'],
    'typo' => ['{{ casts }}', "{{ casts }}\n{{ castz }}", '{{ castz }}'],
]);
