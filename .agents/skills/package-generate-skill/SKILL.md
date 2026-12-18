---
name: package-generate-skill
description: "Use this skill when creating or updating the bundled Laravel Boost skill under resources/boost/skills from the package implementation and package documentation. Trigger after command options, config, model traits, relation names, stubs, publish tags, or README content change."
license: MIT
metadata:
  author: laravel
---

# Package Generate Skill

## Primary Goal

Keep the package's bundled Boost skill accurate, concise, and focused on helping Laravel applications adopt the package.

## Workflow

1. Inspect the package implementation before editing the Boost skill: service provider, command options, config, model traits, stubs, publish tags, and tests.
2. Inspect package documentation: `README.md`, contributing docs, examples, and changelog entries that describe user-facing behavior.
3. Identify the public integration surface only. Run `sap:publish` in a Testbench or scratch app to confirm names and output instead of inferring them.
4. Update `resources/boost/skills/laravel-sap-models/SKILL.md` with practical adoption steps, references, examples, and anti-patterns for Laravel app developers using the package.
5. Preserve front matter, package metadata, and the Boost skill structure: description, primary goal, workflow, references, examples, and anti-patterns.
6. Validate that the Boost skill does not describe internals as public API and does not document features that are not implemented.

## Writing Rules

- Write for consumers installing the package in a Laravel application, not for maintainers changing package internals.
- Prefer short, task-oriented steps over broad explanations.
- Point to concrete files only when they help the consumer understand package adoption.
- Keep examples runnable and aligned with documented package names, config keys, commands, and publish tags.
- Keep the skill small enough for an agent to load and apply quickly.

## References

- `resources/boost/skills/laravel-sap-models/SKILL.md`
- `src/*ServiceProvider.php`
- `src/Commands/PublishCommand.php`
- `src/Concerns/`
- `config/sap-models.php`
- `stubs/`
- `README.md` and its Turkish translation `README.tr.md`
- `tests/`

## Examples

- After adding a new Artisan command, update the Boost skill with when to run it, required options, expected output, and any related config.
- After adding config and publish tags, update the Boost skill with publish commands and the minimum config keys users need to set.
- After changing relation names or the composite key API, update the query examples.

## Anti-Patterns

- Regenerating the Boost skill from documentation alone without checking implementation.
- Documenting private classes, test helpers, or implementation details as consumer API.
- Adding speculative examples for features the package does not provide.
- Removing package metadata that consuming agents need to identify and apply the skill.
