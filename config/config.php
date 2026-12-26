<?php

declare(strict_types=1);

namespace RecruiterDashboard;

final class Config
{
    /** @return array<string, string> */
    public static function loadEnv(?string $envPath = null): array
    {
        $path = $envPath ?? dirname(__DIR__) . '/.env';
        $vars = [];

        if (is_file($path) && is_readable($path)) {
            $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                        continue;
                    }
                    [$key, $val] = explode('=', $trimmed, 2);
                    $key = trim($key);
                    $val = trim($val, " \t\n\r\0\x0B\"'");
                    if ($key !== '') {
                        $vars[$key] = $val;
                    }
                }
            }
        }

        return $vars;
    }

    /** @return array{host: string, port: int, name: string, user: string, pass: string, charset: string, task2_api_url: string} */
    public static function get(): array
    {
        $env = self::loadEnv();
        $pick = static function (string $key, string $default) use ($env): string {
            $sys = getenv($key);
            return ($sys !== false && $sys !== '') ? $sys : ($env[$key] ?? $default);
        };

        return [
            'host' => $pick('DB_HOST', '127.0.0.1'),
            'port' => (int) $pick('DB_PORT', '3306'),
            'name' => $pick('DB_NAME', 'swynex_candidate_workflow'),
            'user' => $pick('DB_USER', 'root'),
            'pass' => $pick('DB_PASS', ''),
            'charset' => $pick('DB_CHARSET', 'utf8mb4'),
            'task2_api_url' => rtrim($pick('TASK2_API_URL', 'http://localhost:8080/SWYNEX-Build-application-API'), '/'),
        ];
    }
}
