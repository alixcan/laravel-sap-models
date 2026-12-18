---
name: laravel-sap-models
description: "Use this skill when a Laravel application reads SAP Business One data through alixcan/laravel-sap-models: publishing models with sap:publish, configuring the SAP connection, querying tables such as OCRD, OITM, ORDR or RDR1, using their relations and composite keys, creating writable models for user-defined tables (UDT, @TABLE), or customizing the model stubs."
license: MIT
metadata:
  author: alixcan
---

# Laravel SAP Models

The package publishes Eloquent models for SAP Business One 9.3 tables into the application. The application owns the published files; the package supplies the traits they use.

## Primary Goal

Publish only the tables the application needs, and query them without writing to SAP.

## Workflow

1. Look for published models in `app/Models/SAP/{Category}/{TABLE}.php` and for overrides in `config/sap-models.php`.
2. Check that the connection exists in `config/database.php`. The default name is `sap`, usually with the `sqlsrv` driver. The application's default connection stays as it is. If it is missing, add it with the values the user gives you, and ask them to put the password in `.env` themselves:

   ```bash
   php artisan sap:connection sap -n --host=10.0.0.5 --database=SBODemo --username=reader --encryption=trust
   ```

3. Publish missing tables. Always pass a selection: without one the command opens an interactive wizard, or fails when there is no terminal.

   ```bash
   php artisan sap:publish --table=OCRD,ORDR,RDR1 --connection=sap
   php artisan sap:publish --business-partners --marketing-documents
   ```

4. Open the published model before querying it. Its docblock lists every field with its description and allowed values, and its methods are the relations that exist.

## Options

- Categories: `--administration`, `--banking`, `--business-partners`, `--finance`, `--general`, `--human-resources`, `--inventory-and-production`, `--marketing-documents`, `--mrp`, `--reports`, `--sales-opportunities`, `--service`, or `--all` (2,546 models).
- `--fillable` adds `$fillable`. `--no-relations` leaves relations out.
- `--path=` and `--namespace=` change the destination.
- `--force` overwrites existing models, including the user's edits. Ask before using it.
- `--writable` leaves out the read-only protection. Only use it when the user explicitly asks to write to SAP.

## User-defined tables

Tables named `@SOMETHING` belong to the customer and may be written to. Create their models with:

```bash
php artisan sap:make-udt @MY_TABLE --connection=sap_write
php artisan sap:make-udt MY_TABLE --field=U_Name,U_Rate:decimal,U_Date:date
```

- The first form reads the fields from SAP. Use the second when there is no connection.
- The model is `App\Models\SAP\UDT\MYTABLE`. It has `$fillable` and no read-only trait.
- Writing needs a connection with a write host: `php artisan sap:connection sap_write --writable`.
- `Code` is usually a string the application must provide, and must be unique.
- Do not write to tables that belong to a user-defined object (UDO). Use the DI API or Service Layer.

## Rules

- Field names keep SAP's exact casing: `$partner->CardName`, not `card_name`.
- Any Eloquent write to a model from `sap:publish` throws `Alixcan\SapModels\Exceptions\ReadOnlyModelException`. Connections added by `sap:connection` have an empty `write` host list, so raw writes, transactions and `Schema` calls fail there with "Database hosts array is empty". That is intended; do not add a write host unless the user wants to write to SAP.
- Relations exist only between published tables. If one is missing, publish the related table, then publish the first model again with `--force`.
- Relation names: `{table}By{Field}` is a `belongsTo`; `{table}Rows` is a `hasMany` and `{table}Row` a `hasOne` to child tables.
- Models with a `COMPOSITE_KEY` constant do not support `find()`. Use `whereCompositeKey()`, and add an `orderBy()` before `chunk()` or `lazy()`.
- `Num` fields are cast to `decimal:6` and return strings. `Date` fields return Carbon instances. Yes/no fields are the strings `'Y'` and `'N'`, so compare them explicitly.
- Pass dates as Carbon instances, to models and queries alike. The connection needs `'date_format' => 'Ymd H:i:s.v'`, which `sap:connection` adds: some SQL Server login languages swap day and month in Laravel's default format.
- The model for the table `CASE` is the class `CASE_`.

## Examples

Open sales orders with their customer and rows:

```php
use App\Models\SAP\MarketingDocuments\ORDR;

$orders = ORDR::query()
    ->with(['ocrdByCardCode', 'rdr1Rows'])
    ->where('DocStatus', 'O')
    ->orderByDesc('DocDate')
    ->paginate();

$orders->first()?->ocrdByCardCode?->CardName;
```

One row of a table with a composite key:

```php
use App\Models\SAP\MarketingDocuments\RDR1;

RDR1::whereCompositeKey(['DocEntry' => 7, 'LineNum' => 0])->first();
```

Customize the generated classes, for example with a base class:

```bash
php artisan vendor:publish --tag=sap-models-stubs
```

Edit `stubs/sap-models/model.stub`, keep its `{{ placeholders }}`, and publish the models again.

## Anti-Patterns

- Publishing `--all` when a few tables are enough.
- Writing models for SAP tables by hand instead of publishing them.
- Guessing field or relation names instead of reading the published model.
- Treating `$model->CANCELED` as a boolean: `'N'` is truthy.
