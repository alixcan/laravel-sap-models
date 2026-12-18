<?php

namespace Alixcan\SapModels\Generation;

use InvalidArgumentException;

class Stub
{
    private const PLACEHOLDER = '/\{\{\s*(\w+)\s*\}\}/';

    private readonly string $contents;

    /**
     * @param  list<string>  $inline  Placeholders for a single value.
     * @param  list<string>  $blocks  Placeholders for whole lines, which need a line of their own.
     * @param  list<string>  $optional  Placeholders the stub may leave out.
     */
    public function __construct(private readonly string $path, array $inline, array $blocks = [], array $optional = [])
    {
        $contents = str_replace("\r\n", "\n", (string) file_get_contents($path));
        $this->contents = (string) preg_replace(self::PLACEHOLDER, '{{ $1 }}', $contents);

        preg_match_all(self::PLACEHOLDER, $this->contents, $matches);
        $known = [...$inline, ...$blocks];

        if ($unknown = array_diff($matches[1], $known)) {
            $this->fail('has unknown placeholders', $unknown);
        }

        if ($missing = array_diff($known, $optional, $matches[1])) {
            $this->fail('is missing required placeholders', $missing);
        }

        // A block behind a comment, for instance, would silently drop the read-only trait.
        $misplaced = array_filter($blocks, fn (string $name) => preg_match('/^.*\{\{ '.$name.' \}\}.*$/m', $this->contents)
            && preg_match_all('/^[ \t]*\{\{ '.$name.' \}\}[ \t]*$/m', $this->contents) !== substr_count($this->contents, "{{ {$name} }}"));

        if ($misplaced) {
            $this->fail('needs these placeholders on a line of their own', $misplaced);
        }
    }

    public function contains(string $pattern): bool
    {
        return preg_match($pattern, $this->contents) === 1;
    }

    /**
     * @param  array<string, string>  $values  An empty value removes its line and one adjacent blank line.
     */
    public function render(array $values): string
    {
        $contents = $this->contents;

        foreach (array_keys($values, '', true) as $name) {
            $line = '[ \t]*\{\{ '.$name.' \}\}[ \t]*\n';
            $contents = (string) preg_replace(["/^{$line}\\n/m", "/\\n\\n{$line}/", "/^{$line}/m"], ['', "\n", ''], $contents);
        }

        // One pass, so placeholders inside a value are left alone.
        return (string) preg_replace_callback(
            '/^[ \t]*\{\{ (\w+) \}\}[ \t]*$|\{\{ (\w+) \}\}/m',
            fn (array $match) => $values[$match[2] ?? $match[1]],
            $contents
        );
    }

    /**
     * @param  array<string>  $placeholders
     */
    private function fail(string $problem, array $placeholders): never
    {
        throw new InvalidArgumentException(sprintf(
            'The stub [%s] %s: %s.', $this->path, $problem,
            implode(', ', array_map(fn ($name) => "{{ {$name} }}", array_unique($placeholders)))
        ));
    }
}
