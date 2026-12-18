<?php

namespace Alixcan\SapModels\Udt;

use Alixcan\SapModels\Generation\ClassName;
use InvalidArgumentException;

/**
 * A user-defined table: "@NAME" in the database.
 */
final class UdtTable
{
    private const TYPES = ['string' => 'nVarChar', 'int' => 'Int', 'decimal' => 'Num', 'date' => 'Date'];

    public readonly string $name;

    public function __construct(string $name)
    {
        $this->name = ltrim(trim($name), '@');

        if (! preg_match('/^\w+$/', $this->name)) {
            throw new InvalidArgumentException("Invalid table name [{$name}]. Use letters, digits and underscores, e.g. @MY_TABLE.");
        }
    }

    public function physicalName(): string
    {
        return '@'.$this->name;
    }

    public function className(): string
    {
        $name = str_replace('_', '', $this->name);

        return ClassName::safe(preg_match('/^[A-Za-z]/', $name) ? $name : 'UDT'.$name);
    }

    /**
     * Fields typed by the user, plus the ones every table with this key has.
     *
     * @param  list<string>  $fields  "U_Name" or "U_Name:type".
     * @param  list<string>  $key
     * @return list<array{string, string, string, int, int, string}>
     */
    public function fieldsFrom(array $fields, array $key): array
    {
        $types = [];

        foreach ($key as $column) {
            $types[$column] = in_array($column, ['DocEntry', 'LineId'], true) ? 'Int' : 'nVarChar';
        }

        if ($key === ['Code']) {
            $types['Name'] = 'nVarChar';
        }

        foreach ($fields as $field) {
            [$name, $type] = array_map('trim', explode(':', $field, 2)) + [1 => 'string'];

            if (! preg_match('/^[A-Za-z_]\w*$/', $name)) {
                throw new InvalidArgumentException("Invalid field name [{$name}].");
            }
            if (! isset(self::TYPES[$type])) {
                throw new InvalidArgumentException("Unknown type [{$type}] for {$name}. Use ".implode(', ', array_keys(self::TYPES)).'.');
            }

            $types[$name] = self::TYPES[$type];
        }

        return array_map(fn (string $name) => [$name, '', $types[$name], 0, 6, ''], array_keys($types));
    }

    /**
     * The key SAP gives each type of user-defined table. Read from the columns, because
     * Laravel cannot read indexes from SQL Server versions before 2017.
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    public static function keyFrom(array $columns): array
    {
        $key = in_array('Code', $columns, true) ? 'Code' : 'DocEntry';

        if (! in_array($key, $columns, true)) {
            throw new InvalidArgumentException('The table has no Code or DocEntry column. Pass --key.');
        }

        return in_array('LineId', $columns, true) ? [$key, 'LineId'] : [$key];
    }

    /**
     * A definition for the ModelGenerator.
     *
     * @param  list<array{string, string, string, int, int, string}>  $fields
     * @param  list<string>  $key
     * @return array<string, mixed>
     */
    public function definition(array $fields, array $key): array
    {
        $types = array_column($fields, 2, 0);

        if ($missing = array_diff($key, array_keys($types))) {
            throw new InvalidArgumentException('The table has no key column '.implode(', ', $missing).'.');
        }

        // SAP maintains the other system columns itself.
        $fillable = array_filter(array_keys($types), fn (string $name) => str_starts_with($name, 'U_')
            || $name === 'Name' || (in_array($name, $key, true) && $types[$name] !== 'Identity'));

        return [
            'table' => $this->physicalName(),
            'title' => 'User-defined table '.$this->physicalName(),
            'category' => 'UDT',
            'class' => $this->className(),
            'key' => $key,
            'fields' => $fields,
            'fillable' => array_values($fillable),
            'belongsTo' => [],
            'children' => [],
        ];
    }
}
