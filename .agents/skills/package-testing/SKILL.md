---
name: package-testing
description: "Use this skill when writing, editing, fixing, or reviewing package tests with Pest 4 and Orchestra Testbench, including TDD, the sap:publish command, generated models, stubs, config, and publishable resources."
license: MIT
metadata:
  author: laravel
---

# Package Testing

## Primary Goal

Prove package behavior with Pest 4, Orchestra Testbench, and the local `tests/TestCase.php` setup before or alongside implementation.

## Workflow

1. Start with TDD: write the smallest failing package test for the requested behavior, then implement the smallest change that makes it pass.
2. Cover happy-path, unhappy-path, and edge-case behavior when the feature has meaningful failure modes.
3. Prefer focused feature tests for package integration behavior and arch tests for broad constraints.
4. Use `vendor/bin/pest --filter ...` while iterating, then `composer test`, `composer analyse` and `composer format` before finishing.
5. When `ModelGenerator`, `Stub` or the stubs change without an intended output change, publish `--all` before and after and diff the two: the default output must stay byte-identical.
6. Keep real package tests in the suite and remove only throwaway tests that were explicitly created for local scaffolding experiments.

## References

- `tests/TestCase.php`
- `tests/Pest.php`
- `tests/PublishCommandTest.php`: options, wizard, overwriting, relations between published tables
- `tests/GeneratedModelTest.php`: casts, relations, composite keys, blocked writes
- `tests/StubTest.php`: custom and invalid stubs
- `tests/Fixtures/CompositeModel.php`: lets PHPStan analyse the traits
- `composer.json` scripts

## Examples

- Test config merge and config override by asserting default package config, then overriding the host config value in the Testbench app.
- Test a command option by publishing a few tables with `--table=` and asserting on `source('BusinessPartners/OCRD')`.
- Test generated behavior by publishing models, creating the tables on the in-memory `sap` connection, and using `model('BusinessPartners\OCRD')`.
- Test a new way to write through Eloquent by adding it to the `blocks every write` dataset.

## Anti-Patterns

- Reusing a fixed namespace for generated classes: PHP cannot unload them, so `TestCase` creates one per test.
- Deleting real package tests because they are inconvenient.
- Relying only on smoke tests when behavior needs assertions.
- Testing implementation details when observable package behavior is available.
- Keeping throwaway scaffolding experiment tests in the package test suite.
