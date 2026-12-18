<?php

namespace Alixcan\SapModels\Database;

use Illuminate\Database\Query\Grammars\SqlServerGrammar;

/**
 * Sends dates in the format of the connection's date_format setting.
 *
 * Laravel's own Y-m-d is ambiguous for datetime columns: login languages such as Turkish
 * read it as year-day-month. Ymd means the same in all of them.
 */
class SapSqlServerGrammar extends SqlServerGrammar
{
    public const DATE_FORMAT = 'Ymd H:i:s.v';

    public function getDateFormat()
    {
        return $this->connection->getConfig('date_format') ?? parent::getDateFormat();
    }
}
