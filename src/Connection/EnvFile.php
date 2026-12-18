<?php

namespace Alixcan\SapModels\Connection;

class EnvFile
{
    public function __construct(private readonly string $path) {}

    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * Replaces the given variables and appends the ones that are missing.
     *
     * @param  array<string, string>  $variables
     */
    public function set(array $variables): void
    {
        $contents = (string) file_get_contents($this->path);
        $new = [];

        foreach ($variables as $name => $value) {
            $line = $name.'='.$this->quote($value);
            $contents = (string) preg_replace_callback("/^{$name}=.*$/m", fn () => $line, $contents, -1, $count);

            if ($count === 0) {
                $new[] = $line;
            }
        }

        if ($new !== []) {
            $contents = rtrim($contents)."\n\n".implode("\n", $new)."\n";
        }

        file_put_contents($this->path, $contents);
    }

    private function quote(string $value): string
    {
        return match (true) {
            preg_match('/^[\w.:-]*$/', $value) === 1 => $value,
            ! str_contains($value, "'") => "'{$value}'",
            default => '"'.addcslashes($value, '\\"$').'"',
        };
    }
}
