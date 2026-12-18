# Laravel SAP Models

[![Latest Version on Packagist](https://img.shields.io/packagist/v/alixcan/laravel-sap-models.svg?style=flat-square)](https://packagist.org/packages/alixcan/laravel-sap-models)
[![Tests](https://github.com/alixcan/laravel-sap-models/actions/workflows/run-tests.yml/badge.svg)](https://github.com/alixcan/laravel-sap-models/actions/workflows/run-tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/alixcan/laravel-sap-models.svg?style=flat-square)](https://packagist.org/packages/alixcan/laravel-sap-models)

**English** | [Türkçe](README.tr.md)

Read-only Eloquent models for SAP Business One 9.3 tables, published by category (12 categories, 2,546 tables). PHP 8.3+, Laravel 12 and 13.

## Installation

```bash
composer require alixcan/laravel-sap-models
```

Add the SAP connection. Your application's default database (e.g. MySQL) stays as it is:

```bash
php artisan sap:connection            # asks for everything
php artisan sap:connection sap_live --host=10.0.0.5 --database=SBODemo --username=reader --encryption=trust
```

The command writes the connection to `config/database.php` and its values to `.env`. The password is not an option, because it would end up in your shell history: enter it when asked, or set `SAP_DB_PASSWORD` in `.env`. Variable names come from the connection name (`SAP_LIVE_DB_HOST` for `sap_live`).

To add it by hand:

```php
'sap' => [
    'driver' => 'sqlsrv',
    'read' => [
        'host' => [env('SAP_DB_HOST', 'localhost')],
    ],
    // No host, so Laravel refuses every write. Models published with --writable need one.
    'write' => [
        'host' => [],
    ],
    'port' => env('SAP_DB_PORT', '1433'),
    'database' => env('SAP_DB_DATABASE'),
    'username' => env('SAP_DB_USERNAME'),
    'password' => env('SAP_DB_PASSWORD', ''),
    'charset' => 'utf8',
    'prefix' => '',
    'prefix_indexes' => true,
    'date_format' => 'Ymd H:i:s.v',
    'encrypt' => env('SAP_DB_ENCRYPT', 'yes'),
    'trust_server_certificate' => env('SAP_DB_TRUST_SERVER_CERTIFICATE', '1'),
],
```

`date_format` is a setting of this package. With some login languages, such as Turkish, SQL Server can read the `2026-12-03` that Laravel sends as 12 March in `datetime` columns. With this setting the package sends dates as `20261203`, which every language reads the same way. Add this line if you defined the connection yourself.

Values for `--encryption`: `trust` (encrypted, accepts the server's self-signed certificate; the default), `verify` (encrypted, verifies the certificate) and `none` (not encrypted). ODBC Driver 18 encrypts by default; if an older SQL Server fails with an SSL/TLS error, set `SAP_DB_ENCRYPT=no`.

## Publishing models

```bash
php artisan sap:publish                                   # asks for everything
php artisan sap:publish --administration                  # one category
php artisan sap:publish --banking --finance --connection=sap_live --fillable
php artisan sap:publish --table=OCRD,ORDR,RDR1            # single tables
php artisan sap:publish --all
```

Models are written to `app/Models/SAP/{Category}/{TABLE}.php`, e.g. `App\Models\SAP\Administration\OUSR`.

| Option | Description |
|---|---|
| `--administration`, `--banking`, ... | Categories. Full list: `php artisan sap:publish --help` |
| `--all` | Every category |
| `--table=` | Comma-separated tables |
| `--connection=` | Connection written into the models (default `sap`) |
| `--fillable` | Adds `$fillable` with every field |
| `--no-relations` | Leaves out relationships |
| `--path=`, `--namespace=` | Target directory and namespace |
| `--writable` | Leaves out the read-only trait |
| `--force` | Overwrites existing models |

To change the defaults: `php artisan vendor:publish --tag=sap-models-config`

## User-defined tables (UDT)

Creates **writable** models for user-defined tables such as `@TABLE_NAME`:

```bash
php artisan sap:make-udt                                          # asks for everything
php artisan sap:make-udt @DAY_FACTOR --connection=sap_write       # reads the fields from SAP
php artisan sap:make-udt RATE --field=U_Name,U_Rate:decimal,U_Date:date   # you type the fields
```

The model is written to `app/Models/SAP/UDT/DAYFACTOR.php`. `$fillable` holds the key, `Name` and the `U_` fields. Field types: `string` (default), `int`, `decimal`, `date`. If the key is not `Code`, pass it, e.g. `--key=DocEntry,LineId`.

By default `sap:connection` adds a connection that refuses writes. Add a separate one that can write for UDTs, preferably with a user that can only write to `@` tables:

```bash
php artisan sap:connection sap_write --writable
```

### What to know when writing

- **Permissions:** The package cannot stop raw queries on `sap_write` from writing to SAP's own tables (`DB::connection('sap_write')->table('OCRD')->update(...)`). Give the user of this connection write access to the `@` tables it needs and nothing else.
- **Transactions:** `DB::transaction()` runs on the default connection and does not roll back UDT rows. Use `DB::connection('sap_write')->transaction(...)`. Your application's database and SAP cannot share one transaction.
- **`Code`:** You provide the value, and it must be unique. "Highest + 1" clashes when two rows arrive at once, and the second one fails.
- **Dates:** Pass Carbon instances to models and queries, not text such as `'20261203'`: in a model, Laravel treats text made only of digits as a Unix timestamp.
- **UDO tables:** Do not write directly to tables that belong to a UDO (user-defined object): SAP manages their numbers and history. Use the DI API or Service Layer.
- **Your own connection:** The commands treat a connection with an empty `write` host (`''` or `[]`) as read-only. Add a separate connection for UDTs.

## Customizing the model templates

```bash
php artisan vendor:publish --tag=sap-models-stubs
```

Edit `model.stub` (the class), `relation.stub` (a relationship method) and `udt.stub` (user-defined tables) in `stubs/sap-models/`; the commands use them automatically. You can delete the files you do not change, and the package's own template is used instead.

For your own base class, for example, replace `extends Model` with `extends \App\Models\SapModel`.

Keep the placeholders: if a required one such as `{{ traits }}` is missing, unknown or not on a line of its own, the command stops without writing any file. Only `{{ docblock }}`, and `{{ type }}` in `relation.stub`, can be removed.

## Read-only models

The `ReadOnlyModel` trait stops every write through Eloquent (`save`, `create`, `delete`, mass `update`, `upsert`, `truncate`...) with a `ReadOnlyModelException`.

Queries written with `DB::connection('sap')->...` do not go through a model, so the trait does not cover them. The connection added by `sap:connection` stops those: its list of `write` hosts is empty, so Laravel cannot open a write connection. For the same reason, transactions and schema queries such as `Schema::getTables()` do not work on this connection.

Raw SQL sent with `DB::select()` uses the read connection and is not blocked. To be certain, use a database user that can only read.

## Relationships

A relationship is only added when the other table's model is published too. If you publish another category later, publish the earlier models again with `--force` to add the relationships; this discards your changes in those files.

```php
$order = ORDR::with('ocrdByCardCode', 'rdr1Rows')->find(7);

$order->ocrdByCardCode->CardName; // {table}By{Field}: belongsTo
$order->rdr1Rows;                 // {table}Rows / {table}Row: hasMany / hasOne
```

Inverse relationships only exist for real header/row tables, where the linking field is part of the child table's primary key.

## Composite primary keys

Eloquent does not support these, and `find()` throws on such models. Use this instead:

```php
RDR1::whereCompositeKey(['DocEntry' => 7, 'LineNum' => 0])->first();
```

Add an `orderBy()` before `chunk()` and `lazy()`.

## Casts

| SAP | Cast |
|---|---|
| Int, Identity | `integer` |
| Num | `decimal:6` (returns a string, so no precision is lost) |
| Date | `date` |
| nVarChar, VarChar, Text | `string` |

The class for the table `CASE` is `CASE_`, because `case` is a reserved word in PHP.

## Development

```bash
composer test
composer analyse
composer format
```

See the [CHANGELOG](CHANGELOG.md) for what has changed.

## License

MIT. See [LICENSE](LICENSE.md) for details.
