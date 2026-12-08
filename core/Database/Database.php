<?php
namespace Core\Database;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    /**
     * Lazily open the connection described by config/database.php, reused for the process lifetime.
     */
    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            $config = require dirname(__DIR__, 2) . '/config/database.php';

            self::$pdo = new PDO(
                sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $config['host'],
                    $config['port'],
                    $config['database'],
                    $config['charset']
                ),
                $config['username'],
                $config['password'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    // Reaproveita a conexão MySQL entre requisições do mesmo worker php-cgi,
                    // evitando o handshake de conexão (~20ms) a cada requisição.
                    PDO::ATTR_PERSISTENT => true,
                ]
            );
        }

        return self::$pdo;
    }
}
