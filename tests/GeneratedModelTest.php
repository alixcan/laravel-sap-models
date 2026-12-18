<?php

use Alixcan\SapModels\Database\ReadOnlyQueryBuilder;
use Alixcan\SapModels\Exceptions\ReadOnlyModelException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $db = DB::connection('sap');
    $db->statement('create table OCRD (CardCode text, CardName text, Balance numeric, CreateDate text)');
    $db->statement('create table ORDR (DocEntry integer, CardCode text, DocDate text)');
    $db->statement('create table RDR1 (DocEntry integer, LineNum integer, ItemCode text, Quantity numeric)');
    $db->table('OCRD')->insert(['CardCode' => 'C1', 'CardName' => 'Acme', 'Balance' => 12.5, 'CreateDate' => '2026-01-02 00:00:00']);
    $db->table('ORDR')->insert(['DocEntry' => 7, 'CardCode' => 'C1', 'DocDate' => '2026-02-03 00:00:00']);
    $db->table('RDR1')->insert([
        ['DocEntry' => 7, 'LineNum' => 0, 'ItemCode' => 'A', 'Quantity' => 1],
        ['DocEntry' => 7, 'LineNum' => 1, 'ItemCode' => 'B', 'Quantity' => 2],
    ]);
});

function publishOrders(string $extra = ''): void
{
    test()->artisan("sap:publish --table=OCRD,ORDR,RDR1 {$extra}")->assertSuccessful();
}

it('casts attributes and finds by primary key', function () {
    publishOrders();
    $partner = model('BusinessPartners\OCRD')::find('C1');

    expect($partner->Balance)->toBe('12.500000')
        ->and($partner->CreateDate)->toBeInstanceOf(Carbon::class)
        ->and($partner->getKey())->toBe('C1')
        ->and(model('MarketingDocuments\ORDR')::find(7)->DocEntry)->toBe(7);
});

it('loads relations', function () {
    publishOrders();
    $order = model('MarketingDocuments\ORDR')::with('ocrdByCardCode', 'rdr1Rows')->withCount('rdr1Rows')->first();

    expect($order->ocrdByCardCode->CardName)->toBe('Acme')
        ->and($order->rdr1Rows->pluck('ItemCode')->all())->toBe(['A', 'B'])
        ->and($order->rdr1_rows_count)->toBe(2)
        ->and($order->rdr1Rows[1]->ordrByDocEntry->is($order))->toBeTrue();
});

it('supports composite keys', function () {
    publishOrders();
    $class = model('MarketingDocuments\RDR1');
    $rows = $class::orderBy('LineNum')->get();

    expect($rows->unique())->toHaveCount(2)
        ->and($rows[0]->is($rows[1]))->toBeFalse()
        ->and($class::whereCompositeKey(['DocEntry' => 7, 'LineNum' => 1])->sole()->ItemCode)->toBe('B')
        ->and(fn () => $class::whereCompositeKey(['DocEntry' => 7]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $class::find(7))->toThrow(LogicException::class, 'whereCompositeKey');
});

it('blocks every write', function (Closure $write) {
    publishOrders('--fillable');
    $db = DB::connection('sap');
    $state = fn () => json_encode([$db->table('OCRD')->get(), $db->table('ORDR')->get(), $db->table('RDR1')->get()]);
    $before = $state();

    expect(fn () => $write(model('BusinessPartners\OCRD'), model('MarketingDocuments\ORDR')))
        ->toThrow(ReadOnlyModelException::class)
        ->and($state())->toBe($before);
})->with([
    'save' => [fn ($ocrd) => (new $ocrd(['CardCode' => 'C2']))->save()],
    'saveQuietly' => [fn ($ocrd) => (new $ocrd(['CardCode' => 'C2']))->saveQuietly()],
    'create' => [fn ($ocrd) => $ocrd::create(['CardCode' => 'C2'])],
    'forceCreate' => [fn ($ocrd) => $ocrd::forceCreate(['CardCode' => 'C2'])],
    'firstOrCreate' => [fn ($ocrd) => $ocrd::firstOrCreate(['CardCode' => 'C2'])],
    'updateOrCreate' => [fn ($ocrd) => $ocrd::updateOrCreate(['CardCode' => 'C1'], ['CardName' => 'X'])],
    'model update' => [fn ($ocrd) => $ocrd::first()->update(['CardName' => 'X'])],
    'model increment' => [fn ($ocrd) => $ocrd::first()->increment('Balance')],
    'model delete' => [fn ($ocrd) => $ocrd::first()->delete()],
    'deleteQuietly' => [fn ($ocrd) => $ocrd::first()->deleteQuietly()],
    'destroy' => [fn ($ocrd) => $ocrd::destroy('C1')],
    'mass update' => [fn ($ocrd) => $ocrd::where('CardCode', 'C1')->update(['CardName' => 'X'])],
    'mass delete' => [fn ($ocrd) => $ocrd::where('CardCode', 'C1')->delete()],
    'insert' => [fn ($ocrd) => $ocrd::insert(['CardCode' => 'C2'])],
    'insertOrIgnore' => [fn ($ocrd) => $ocrd::insertOrIgnore(['CardCode' => 'C2'])],
    'upsert' => [fn ($ocrd) => $ocrd::upsert([['CardCode' => 'C2']], ['CardCode'])],
    'truncate' => [fn ($ocrd) => $ocrd::truncate()],
    'toBase' => [fn ($ocrd) => $ocrd::query()->toBase()->update(['CardName' => 'X'])],
    'relation create' => [fn ($ocrd, $ordr) => $ordr::first()->rdr1Rows()->create(['LineNum' => 9])],
    'relation update' => [fn ($ocrd, $ordr) => $ordr::first()->rdr1Rows()->update(['ItemCode' => 'X'])],
]);

// Fails when a Laravel release adds a write method that the read-only builder misses.
it('covers every write method of the query builder', function () {
    $missing = collect((new ReflectionClass(Builder::class))->getMethods(ReflectionMethod::IS_PUBLIC))
        ->map->getName()
        ->filter(fn ($name) => preg_match('/^(insert|update|upsert|delete|truncate|increment|decrement)/', $name))
        ->reject(fn ($name) => (new ReflectionMethod(ReadOnlyQueryBuilder::class, $name))->class === ReadOnlyQueryBuilder::class);

    expect($missing->all())->toBe([]);
});

it('can publish writable models', function () {
    publishOrders('--writable --fillable');
    model('BusinessPartners\OCRD')::first()->update(['CardName' => 'New']);

    expect(DB::connection('sap')->table('OCRD')->value('CardName'))->toBe('New');
});
