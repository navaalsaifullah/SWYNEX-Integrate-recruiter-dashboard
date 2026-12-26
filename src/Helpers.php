<?php

declare(strict_types=1);

namespace RecruiterDashboard;

final class Helpers
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function csvSafe(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }

    public static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($_SESSION['rd_csrf']) || !is_string($_SESSION['rd_csrf'])) {
            $_SESSION['rd_csrf'] = bin2hex(random_bytes(24));
        }
        return $_SESSION['rd_csrf'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $expected = $_SESSION['rd_csrf'] ?? '';
        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }

    public static function badgeClass(string $color): string
    {
        return match ($color) {
            'slate' => 'badge-slate',
            'blue' => 'badge-blue',
            'indigo' => 'badge-indigo',
            'cyan' => 'badge-cyan',
            'amber' => 'badge-amber',
            'violet' => 'badge-violet',
            'emerald' => 'badge-emerald',
            'rose' => 'badge-rose',
            'orange' => 'badge-orange',
            'gray' => 'badge-gray',
            default => 'badge-slate',
        };
    }

    /** @param array<string, mixed> $payload */
    public static function jsonResponse(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    /** @param array<string, string> $overrides */
    public static function queryUrl(array $current, array $overrides): string
    {
        $merged = array_merge($current, $overrides);
        $clean = [];
        foreach ($merged as $k => $v) {
            if ($v !== '') {
                $clean[$k] = $v;
            }
        }
        return $clean === [] ? 'index.php' : 'index.php?' . http_build_query($clean);
    }
}
