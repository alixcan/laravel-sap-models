<?php

use Dotenv\Dotenv;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    // Real files in a directory of their own, so Testbench's skeleton stays untouched.
    $this->root = sys_get_temp_dir().'/sap-connection-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->root.'/config');
    File::copy(dirname(__DIR__).'/vendor/laravel/framework/config/database.php', $this->root.'/config/database.php');
    File::put($this->root.'/.env', "APP_NAME=Demo\n");

    $this->app->useConfigPath($this->root.'/config');
    $this->app->useEnvironmentPath($this->root);
    config()->set('database.connections.sap', null);
});

afterEach(fn () => File::deleteDirectory($this->root));

function addedConnection(string $name = 'sap'): ?array
{
    return (require test()->root.'/config/database.php')['connections'][$name] ?? null;
}

function envValues(): array
{
    return Dotenv::parse(File::get(test()->root.'/.env'));
}

const CONNECTION_OPTIONS = '--host=10.0.0.5 --database=SBODemo --username=reader';

it('adds a connection from one line', function () {
    $before = require $this->root.'/config/database.php';

    $this->artisan('sap:connection sap_live -n --encryption=none '.CONNECTION_OPTIONS)
        ->expectsOutputToContain('password is empty')
        ->assertSuccessful();

    $after = require $this->root.'/config/database.php';
    expect($after['connections'])->toHaveKey('sap_live');
    unset($after['connections']['sap_live']);
    expect($after)->toBe($before)
        ->and(envValues())->toBe([
            'APP_NAME' => 'Demo',
            'SAP_LIVE_DB_HOST' => '10.0.0.5',
            'SAP_LIVE_DB_PORT' => '1433',
            'SAP_LIVE_DB_DATABASE' => 'SBODemo',
            'SAP_LIVE_DB_USERNAME' => 'reader',
            'SAP_LIVE_DB_PASSWORD' => '',
            'SAP_LIVE_DB_ENCRYPT' => 'no',
            'SAP_LIVE_DB_TRUST_SERVER_CERTIFICATE' => '1',
        ]);
});

it('asks for the settings and keeps the password out of the config', function (string $password) {
    $this->artisan('sap:connection')
        ->expectsQuestion('Server name or address', 'SRV\SAP')
        ->expectsQuestion('Port', '')
        ->expectsQuestion('Company database', 'SBO Demo')
        ->expectsQuestion('Database user', 'reader')
        ->expectsQuestion('Password', $password)
        ->expectsQuestion('Encryption', 'trust')
        ->assertSuccessful();

    expect(envValues())->toMatchArray([
        'SAP_DB_HOST' => 'SRV\SAP', 'SAP_DB_PORT' => '', 'SAP_DB_DATABASE' => 'SBO Demo', 'SAP_DB_PASSWORD' => $password,
    ])->and(File::get($this->root.'/config/database.php'))->not->toContain($password);
})->with(['p4ss#w ord$1', 'a\'b"c\\d${APP_NAME}', 'back\\slash"quote']);

it('updates variables that are already in .env', function () {
    File::append($this->root.'/.env', "SAP_DB_HOST=old\nLAST=1\n");

    $this->artisan('sap:connection -n '.CONNECTION_OPTIONS)->assertSuccessful();

    expect(envValues())->toMatchArray(['SAP_DB_HOST' => '10.0.0.5', 'LAST' => '1'])
        ->and(substr_count(File::get($this->root.'/.env'), 'SAP_DB_HOST='))->toBe(1);
});

it('changes nothing when the input is invalid', function (string $arguments, string $message) {
    $config = File::get($this->root.'/config/database.php');

    $this->artisan("sap:connection -n {$arguments}")->expectsOutputToContain($message)->assertFailed();

    expect(File::get($this->root.'/config/database.php'))->toBe($config)
        ->and(File::get($this->root.'/.env'))->toBe("APP_NAME=Demo\n");
})->with([
    'existing connection' => ['mysql '.CONNECTION_OPTIONS, 'already exists'],
    'bad name' => ['sap-live '.CONNECTION_OPTIONS, 'Invalid connection name'],
    'no host' => ['sap --database=x --username=y', '--host'],
    'bad port' => ['sap --port=abc '.CONNECTION_OPTIONS, 'must be a number'],
    'bad encryption' => ['sap --encryption=maybe '.CONNECTION_OPTIONS, 'must be one of'],
]);

it('edits differently formatted config files', function (string $code) {
    File::put($this->root.'/config/database.php', $code);

    $this->artisan('sap:connection -n '.CONNECTION_OPTIONS)->assertSuccessful();

    $connections = (require $this->root.'/config/database.php')['connections'];
    expect(array_keys($connections))->toBe(['mysql', 'sap']);
})->with([
    'no trailing comma' => ["<?php return ['connections' => ['mysql' => ['options' => ['x']]], 'redis' => []];"],
    'trailing comment' => ["<?php\nreturn [\n    'connections' => [\n        'mysql' => [] // the 'connections' => [ of the app\n    ],\n];\n"],
    'Windows line endings' => ["<?php\r\nreturn [\r\n    'connections' => [\r\n        'mysql' => [],\r\n    ],\r\n];\r\n"],
]);

it('prints the connection when the config file cannot be edited', function () {
    File::put($this->root.'/config/database.php', $code = '<?php return array_merge([], []);');

    $this->artisan('sap:connection -n '.CONNECTION_OPTIONS)
        ->expectsOutputToContain('Add this connection yourself')
        ->expectsOutputToContain("'driver' => 'sqlsrv'")
        ->assertSuccessful();

    expect(File::get($this->root.'/config/database.php'))->toBe($code);
});

it('creates a connection that reads but refuses raw writes', function () {
    $this->artisan('sap:connection -n '.CONNECTION_OPTIONS)->assertSuccessful();

    $database = $this->root.'/sap.sqlite';
    (new PDO("sqlite:{$database}"))->exec("create table OCRD (CardCode text); insert into OCRD values ('C1')");
    config()->set('database.connections.sap', ['driver' => 'sqlite', 'database' => $database] + addedConnection());
    $db = DB::connection('sap');

    expect($db->table('OCRD')->value('CardCode'))->toBe('C1')
        ->and(fn () => $db->table('OCRD')->insert(['CardCode' => 'C2']))->toThrow(QueryException::class, 'hosts array is empty')
        ->and(fn () => $db->statement('delete from OCRD'))->toThrow(QueryException::class, 'hosts array is empty')
        ->and(fn () => $db->transaction(fn () => null))->toThrow(InvalidArgumentException::class)
        ->and($db->table('OCRD')->count())->toBe(1);
});

it('can be added from the publish wizard', function () {
    $this->artisan('sap:publish')
        ->expectsQuestion('Which categories do you want to publish?', ['mrp'])
        ->expectsQuestion('Which database connection should the models use?', '@new')
        ->expectsQuestion('Name of the connection', 'sap_live')
        ->expectsQuestion('Server name or address', '10.0.0.5')
        ->expectsQuestion('Port', '1433')
        ->expectsQuestion('Company database', 'SBODemo')
        ->expectsQuestion('Database user', 'reader')
        ->expectsQuestion('Password', 'secret')
        ->expectsQuestion('Encryption', 'none')
        ->expectsConfirmation('Add a $fillable list to the models?', 'no')
        ->expectsConfirmation('Add relationships between published tables?', 'yes')
        ->doesntExpectOutputToContain('is not defined')
        ->assertSuccessful();

    expect(addedConnection('sap_live'))->not->toBeNull()
        ->and(source('MRP/MSN3'))->toContain("\$connection = 'sap_live'");
});

it('adds a connection that can write on request', function () {
    $this->artisan('sap:connection sap_write -n --writable '.CONNECTION_OPTIONS)->assertSuccessful();

    expect(addedConnection('sap_write'))->toHaveKey('host')->not->toHaveKeys(['read', 'write'])
        ->and(array_keys(config('database.connections.sap_write')))->toBe(array_keys(addedConnection('sap_write')));
});

it('sends every date in a format that all login languages read alike', function () {
    $this->artisan('sap:connection sap_write -n --writable '.CONNECTION_OPTIONS)->assertSuccessful();
    config()->set('database.connections.plain', ['date_format' => null] + config('database.connections.sap_write'));

    // The real sqlsrv connection and grammar, on top of SQLite.
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec('create table "@T" (Code text primary key, Name text, U_D text)');
    $this->app->bind('db.connector.sqlsrv', fn () => new class($pdo)
    {
        public function __construct(private PDO $pdo) {}

        public function connect(): PDO
        {
            return $this->pdo;
        }
    });
    $this->artisan('sap:make-udt T -c sap_write --field=U_D:date')
        ->doesntExpectOutputToContain('date_format')
        ->assertSuccessful();

    $class = model('UDT\T');
    $date = now()->setDate(2026, 12, 3)->startOfDay();
    $stored = fn () => array_unique($pdo->query('select U_D from "@T"')->fetchAll(PDO::FETCH_COLUMN));

    $class::create(['Code' => '1', 'U_D' => $date]);
    $class::insert(['Code' => '2', 'U_D' => $date]);
    expect($stored())->toBe(['20261203 00:00:00.000']);

    $class::query()->update(['U_D' => $date->copy()->addDay()]);
    expect($stored())->toBe(['20261204 00:00:00.000'])
        ->and($class::where('U_D', $date->copy()->addDay())->count())->toBe(2)
        ->and($class::all()->first()->U_D->toDateString())->toBe('2026-12-04')
        ->and(DB::connection('plain')->prepareBindings([$date]))->toBe(['2026-12-03 00:00:00.000']);
});

it('warns about a connection without a date format', function () {
    config()->set('database.connections.own', ['driver' => 'sqlsrv', 'host' => 'x']);

    $this->artisan('sap:publish --table=OCRD -c own')->expectsOutputToContain("Add 'date_format'")->assertSuccessful();
});
