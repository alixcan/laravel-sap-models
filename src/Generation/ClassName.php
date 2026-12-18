<?php

namespace Alixcan\SapModels\Generation;

final class ClassName
{
    /** Names PHP reserves for types, which its tokenizer does not report as keywords. */
    private const TYPES = [
        'self', 'parent', 'int', 'float', 'bool', 'string', 'true', 'false', 'null',
        'void', 'iterable', 'object', 'mixed', 'never', 'enum', 'resource', 'numeric',
    ];

    /**
     * Appends an underscore to names that PHP does not accept for a class.
     */
    public static function safe(string $name): string
    {
        $isKeyword = token_get_all("<?php {$name}")[1][0] !== T_STRING;

        return $isKeyword || in_array(strtolower($name), self::TYPES, true) ? $name.'_' : $name;
    }
}
