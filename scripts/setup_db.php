<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use RecruiterDashboard\Config;
use RecruiterDashboard\Database;

function runSqlFile(PDO $pdo, string $path): int
{
    $sql = file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException("Could not read {$path}");
    }

    $lines = array_filter(
        preg_split('/\R/', $sql) ?: [],
        static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
    );
    $clean = implode("\n", $lines);

    $statements = [];
    $buf = '';
    $inSingle = false;
    $inDouble = false;
    $len = strlen($clean);

    for ($i = 0; $i < $len; $i++) {
        $ch = $clean[$i];
        $prev = $i > 0 ? $clean[$i - 1] : '';
        if ($ch === "'" && !$inDouble && $prev !== '\\') {
            $inSingle = !$inSingle;
        } elseif ($ch === '"' && !$inSingle && $prev !== '\\') {
            $inDouble = !$inDouble;
        }
        if ($ch === ';' && !$inSingle && !$inDouble) {
            $stmt = trim($buf);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    if (trim($buf) !== '') {
        $statements[] = trim($buf);
    }

    foreach ($statements as $stmt) {
        $pdo->exec($stmt);
    }

    return count($statements);
}

try {
    $server = Database::connect(selectDatabase: false);
    $cfg = Config::get();
    $version = (string) $server->query('SELECT VERSION()')->fetchColumn();

    $schemaCount = runSqlFile($server, DASHBOARD_ROOT . '/database/schema.sql');
    $seedCount = runSqlFile($server, DASHBOARD_ROOT . '/database/seed.sql');

    $pdo = Database::connect(selectDatabase: true);
    $apps = (int) $pdo->query('SELECT COUNT(*) FROM applications')->fetchColumn();

    echo "Database ready: {$cfg['name']} ({$version}) on PHP " . PHP_VERSION . "\n";
    echo "Schema statements: {$schemaCount}, seed statements: {$seedCount}, applications: {$apps}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Setup failed: {$e->getMessage()}\n");
    exit(1);
}
