<?php

declare(strict_types=1);

namespace RecruiterDashboard;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(bool $selectDatabase = true): PDO
    {
        if ($selectDatabase && self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $cfg = Config::get();
        $dsn = sprintf(
            'mysql:host=%s;port=%d;%scharset=%s',
            $cfg['host'],
            $cfg['port'],
            $selectDatabase ? "dbname={$cfg['name']};" : '',
            $cfg['charset']
        );

        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);

        if ($selectDatabase) {
            self::$pdo = $pdo;
        }

        return $pdo;
    }
}
