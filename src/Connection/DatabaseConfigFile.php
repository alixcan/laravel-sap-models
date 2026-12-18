<?php

namespace Alixcan\SapModels\Connection;

use ParseError;
use RuntimeException;

/**
 * Adds a connection to config/database.php and leaves the rest of the file as it is.
 */
class DatabaseConfigFile
{
    public function __construct(private readonly string $path) {}

    /**
     * Reads the file itself, because the loaded configuration may be cached.
     */
    public function has(string $connection): bool
    {
        return is_file($this->path) && isset((require $this->path)['connections'][$connection]);
    }

    /**
     * @param  string  $entry  The array entry, indented for config/database.php.
     */
    public function add(string $entry): void
    {
        $code = is_file($this->path) ? (string) file_get_contents($this->path) : '';
        [$last, $close] = $this->endOfConnections($code);

        $head = rtrim(substr($code, 0, $close));

        if (! in_array($code[$last - 1], [',', '['], true)) {
            $head = substr_replace($head, ',', $last, 0);
        }

        $new = $head."\n\n".$entry."\n\n    ".substr($code, $close);

        if (str_contains($code, "\r\n")) {
            $new = (string) preg_replace('/\r?\n/', "\r\n", $new);
        }

        if (! $this->isValid($new)) {
            throw new RuntimeException("Could not edit [{$this->path}].");
        }

        file_put_contents($this->path, $new);
    }

    private function isValid(string $code): bool
    {
        try {
            return token_get_all($code, TOKEN_PARSE) !== [];
        } catch (ParseError) {
            return false;
        }
    }

    /**
     * @return array{int, int} Offsets of the end of the last element, and of the closing bracket.
     */
    private function endOfConnections(string $code): array
    {
        $depth = $offset = $last = 0;
        $inside = false;
        $previous = [];

        foreach (token_get_all($code) as $token) {
            [$id, $text] = is_array($token) ? $token : [null, $token];

            if ($text === '[') {
                $depth++;
                $inside = $inside || ($depth === 2 && $previous === ['connections', '=>']);
            } elseif ($text === ']') {
                if ($inside && $depth === 2) {
                    return [$last, $offset];
                }

                $depth--;
            }

            $offset += strlen($text);

            if (! in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $last = $offset;
                $previous = [$previous[1] ?? '', trim($text, '\'"')];
            }
        }

        throw new RuntimeException("Could not find the connections array in [{$this->path}].");
    }
}
