<?php
/** Create and reuse the API's MariaDB connection. */

class Database
{
    private static ?PDO $connection = null;

    /** Connect once using private configuration and return the PDO connection. */
    public static function getConnection(array $config): PDO
    {
        if (self::$connection === null) {
            // A local socket is useful for isolated testing; hosting uses host and port.
            $server = isset($config['socket'])
                ? 'unix_socket=' . $config['socket']
                : 'host=' . $config['host'] . ';port=' . $config['port'];

            $dsn = 'mysql:' . $server . ';dbname=' . $config['database'] . ';charset=utf8mb4';
            $connection = new PDO($dsn, $config['username'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            $connection->exec("SET time_zone = '+08:00'");
            self::$connection = $connection;
        }

        return self::$connection;
    }
}
