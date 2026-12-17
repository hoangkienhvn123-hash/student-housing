<?php
class Database {
    private static ?PDO $pdo = null;
    public static function get(): PDO {
        if (!self::$pdo) {
            $c = require __DIR__ . '/../config/config.php';
            $port = (int)($c['db_port'] ?? 3306);
            self::$pdo = new PDO(
                "mysql:host={$c['db_host']};port={$port};dbname={$c['db_name']};charset=utf8mb4",
                $c['db_user'], $c['db_pass'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'",   // giờ Việt Nam, khớp với PHP
                ]
            );
        }
        return self::$pdo;
    }
}
