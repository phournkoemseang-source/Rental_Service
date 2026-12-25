<?php

namespace App\Support;

use Illuminate\Database\Connectors\MySqlConnector;
use PDO;

/**
 * Opens the database connection with one setup command instead of several.
 * The database is far from the server, so every extra message costs ~0.2 s.
 */
class FastMySqlConnector extends MySqlConnector
{
    public function connect(array $config)
    {
        $modes = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
        $options = $this->getOptions($config);
        $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET collation_connection='{$config['collation']}', sql_mode='{$modes}'";

        return $this->createConnection($this->getDsn($config) . ";charset={$config['charset']}", $config, $options);
    }
}
