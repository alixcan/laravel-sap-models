# Laravel SAP Models

A Laravel package that publishes read-only Eloquent models for SAP Business One 9.3 tables, by category, with `php artisan sap:publish`. `php artisan sap:connection` adds the database connection. `php artisan sap:make-udt` creates writable models for user-defined tables (`@TABLE`).

## Conventions

- Models are read-only by default. Never weaken `ReadOnlyModel` or `ReadOnlyQueryBuilder`; only `--writable` and `sap:make-udt` leave the trait out.
- The default output of the generator is a public contract: relation names, casts and paths end up in other people's projects.
- `resources/schema` is compiled. Do not edit it by hand. It is built by `tools/build-schema.php` in the parent repository, from the raw CSVs.
- The publish command streams the schema one table at a time. Do not load a whole category into memory.
- The service provider uses `spatie/laravel-package-tools`.
- `README.md` is in English and `README.tr.md` is its Turkish translation. Change both together. Code, comments, command output and skills are in English.

## Commands

- Tests: `composer test`
- Static analysis: `composer analyse`
- Formatting: `composer format`

## Local skills

- `package-testing`: adding or changing tests.
- `package-compatibility`: reviewing code, dependencies or CI against the PHP and Laravel matrix.
- `package-release`: preparing a changelog, release notes or tags.
- `package-generate-skill`: updating the Boost skill in `resources/boost/skills` after user-facing changes.
