<?php

use Alixcan\SapModels\Concerns\HasCompositeKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->database = sys_get_temp_dir().'/sap-udt-'.bin2hex(random_bytes(6)).'.sqlite';
    $this->pdo = new PDO("sqlite:{$this->database}");
    $this->pdo->exec('create table "@ALIX_GUN_CARPAN" (Code nvarchar(50) primary key, Name nvarchar(100), U_Carpan numeric(19,4), U_Gun smallint, U_Tarih datetime)');

    $sqlite = ['driver' => 'sqlite', 'database' => $this->database, 'prefix' => ''];
    config()->set('database.connections.sap', $sqlite + ['read' => ['host' => ['x']], 'write' => ['host' => []]]);
    config()->set('database.connections.sap_write', $sqlite);
});

afterEach(fn () => File::delete($this->database));

it('reads the fields over a connection that refuses writes', function () {
    $this->artisan('sap:make-udt @ALIX_GUN_CARPAN')
        ->expectsOutputToContain('refuses writes')
        ->assertSuccessful();

    expect(source('UDT/ALIXGUNCARPAN'))
        ->toContain("\$table = '@ALIX_GUN_CARPAN'", "\$primaryKey = 'Code'", "\$keyType = 'string'", '$incrementing = false',
            "'U_Carpan' => 'decimal:4'", "'U_Gun' => 'integer'", "'U_Tarih' => 'date'")
        ->not->toContain('ReadOnlyModel', '{{');
});

it('creates a model that can write', function () {
    $this->artisan('sap:make-udt ALIX_GUN_CARPAN --connection=sap_write')
        ->doesntExpectOutputToContain('refuses writes')
        ->assertSuccessful();

    $class = model('UDT\ALIXGUNCARPAN');
    $row = $class::create(['Code' => '0001', 'Name' => 'Ocak', 'U_Carpan' => 1.5, 'U_Gun' => 31, 'U_Tarih' => '2026-12-03']);

    expect($row->U_Tarih->toDateString())->toBe('2026-12-03')
        ->and($this->pdo->query('select U_Tarih from "@ALIX_GUN_CARPAN"')->fetchColumn())->toBe('20261203 00:00:00.000');

    // The format SQL Server returns.
    $this->pdo->exec("update \"@ALIX_GUN_CARPAN\" set U_Tarih = '2026-12-03 00:00:00.000'");
    $found = $class::find('0001');
    expect($found->Code)->toBe('0001')
        ->and($found->U_Carpan)->toBe('1.5000')
        ->and($found->U_Tarih)->toBeInstanceOf(Carbon::class)
        ->and($found->U_Tarih->toDateString())->toBe('2026-12-03')
        ->and($found->isDirty())->toBeFalse();

    $found->update(['Name' => 'Aralık']);
    expect($class::sole()->Name)->toBe('Aralık');

    $found->delete();
    expect($class::count())->toBe(0);
});

it('accepts typed fields without a connection', function () {
    $this->artisan('sap:make-udt ORAN -c nowhere --field=U_Ad,U_Oran:decimal --field=U_Tarih:date')
        ->expectsOutputToContain('is not defined')
        ->assertSuccessful();

    $model = new (model('UDT\ORAN'));
    expect($model->getFillable())->toBe(['Code', 'Name', 'U_Ad', 'U_Oran', 'U_Tarih'])
        ->and($model->getCasts())->toMatchArray(['U_Ad' => 'string', 'U_Oran' => 'decimal:6', 'U_Tarih' => 'date']);
});

it('leaves system columns out of fillable and saves rows by their composite key', function () {
    $this->pdo->exec('create table "@SATIR" (DocEntry int, LineId int, Object nvarchar(20), LogInst int, U_Ad nvarchar(50), primary key (DocEntry, LineId))');
    $this->pdo->exec('insert into "@SATIR" (DocEntry, LineId, U_Ad) values (1, 1, \'a\'), (1, 2, \'b\')');

    $this->artisan('sap:make-udt SATIR -c sap_write')->expectsOutputToContain('UDO')->assertSuccessful();

    $class = model('UDT\SATIR');
    expect((new $class)->getFillable())->toBe(['DocEntry', 'LineId', 'U_Ad'])
        ->and(class_uses($class))->toContain(HasCompositeKey::class);

    $row = $class::whereCompositeKey(['DocEntry' => 1, 'LineId' => 2])->sole();
    $row->update(['U_Ad' => 'c']);

    expect($class::orderBy('LineId')->pluck('U_Ad')->all())->toBe(['a', 'c'])
        ->and($row->fresh()->U_Ad)->toBe('c');

    expect($row->delete())->toBeTrue()
        ->and($row->exists)->toBeFalse()
        ->and($row->getKeyName())->toBeNull()
        ->and($class::pluck('LineId')->all())->toBe([1]);
});

it('lets the database number an identity key', function () {
    $this->pdo->exec('create table "@SAYAC" (Code integer primary key autoincrement, Name nvarchar(100))');
    $this->artisan('sap:make-udt SAYAC -c sap_write')->assertSuccessful();

    expect(model('UDT\SAYAC')::create(['Name' => 'x'])->Code)->toBe(1)
        ->and((new (model('UDT\SAYAC')))->getFillable())->toBe(['Name']);
});

it('reads the fields in the wizard', function () {
    $this->artisan('sap:make-udt')
        ->expectsQuestion('Which user-defined table?', '@ALIX_GUN_CARPAN')
        ->expectsQuestion('Which database connection should the models use?', 'sap_write')
        ->expectsQuestion('Where should the fields come from?', 'read')
        ->expectsOutputToContain('5 fillable fields')
        ->assertSuccessful();
});

it('falls back to typing in the wizard when the table cannot be read', function () {
    $this->artisan('sap:make-udt')
        ->expectsQuestion('Which user-defined table?', 'YOK')
        ->expectsQuestion('Which database connection should the models use?', 'sap_write')
        ->expectsQuestion('Where should the fields come from?', 'read')
        ->expectsOutputToContain('does not exist')
        ->expectsQuestion('Primary key', 'Code')
        ->expectsQuestion('Fields', 'U_Ad, U_Adet:int')
        ->assertSuccessful();

    expect((new (model('UDT\YOK')))->getFillable())->toBe(['Code', 'Name', 'U_Ad', 'U_Adet']);
});

it('writes nothing when it fails', function (string $arguments, string $message) {
    $this->artisan("sap:make-udt {$arguments}")->expectsOutputToContain($message)->assertFailed();

    expect(File::exists($this->output))->toBeFalse();
})->with([
    'no table' => ['-n', 'Pass the name'],
    'bad name' => ['MY-TABLE', 'Invalid table name'],
    'unknown table' => ['YOK', 'Pass the fields yourself'],
    'unknown connection' => ['YOK -c nowhere', 'is not defined'],
    'bad type' => ['YOK --field=U_A:money', 'Unknown type'],
    'bad key' => ['ALIX_GUN_CARPAN --key=Nope', 'no key column'],
]);

it('keeps an existing model unless forced', function () {
    $this->artisan('sap:make-udt ORAN --field=U_Ad')->assertSuccessful();
    $this->artisan('sap:make-udt ORAN --field=U_Yeni')->expectsOutputToContain('already exists')->assertFailed();
    expect(source('UDT/ORAN'))->toContain('U_Ad');

    $this->artisan('sap:make-udt ORAN --field=U_Yeni --force')->assertSuccessful();
    expect(source('UDT/ORAN'))->toContain('U_Yeni');
});

it('makes valid class names', function (string $table, string $class) {
    $this->artisan("sap:make-udt {$table} --field=U_Ad")->assertSuccessful();

    expect(class_exists(model("UDT\\{$class}")))->toBeTrue();
})->with([['LIST', 'LIST_'], ['2026_ORAN', 'UDT2026ORAN'], ['STRING', 'STRING_']]);
