<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use RecruiterDashboard\ApiClient;
use RecruiterDashboard\Config;
use RecruiterDashboard\DashboardService;
use RecruiterDashboard\Database;
use RecruiterDashboard\Helpers;
use RecruiterDashboard\WorkflowEngine;

$action = (string) ($_GET['action'] ?? 'list');

try {
    $pdo = Database::connect();
    $service = new DashboardService($pdo);
    $engine = new WorkflowEngine($pdo);
    $apiClient = new ApiClient(Config::get()['task2_api_url']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'review') {
        $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!Helpers::verifyCsrf(is_string($csrfHeader) ? $csrfHeader : null)) {
            Helpers::jsonResponse(['ok' => false, 'code' => 'CSRF_INVALID', 'message' => 'Invalid CSRF token.'], 403);
        }

        $raw = file_get_contents('php://input');
        $body = $raw !== false && trim($raw) !== '' ? (json_decode($raw, true) ?? []) : [];
        if (!is_array($body)) {
            $body = [];
        }

        $appId = trim((string) ($body['application_id'] ?? ''));
        $toState = trim((string) ($body['to_state'] ?? ''));
        $actorRole = trim((string) ($body['actor_role'] ?? ''));
        $reason = trim((string) ($body['reason'] ?? ''));

        // Try the Task 2 REST API first; fall back to direct MySQL if offline.
        $result = $apiClient->updateStatus($appId, $toState, $actorRole, $reason)
            ?? $engine->transition($appId, $toState, $actorRole, $reason);

        Helpers::jsonResponse($result, $result['http_status']);
    }

    $filters = [
        'search' => trim((string) ($_GET['search'] ?? '')),
        'status' => trim((string) ($_GET['status'] ?? '')),
        'state' => trim((string) ($_GET['state'] ?? '')),
        'role' => trim((string) ($_GET['role'] ?? '')),
        'reviewer_role' => trim((string) ($_GET['reviewer_role'] ?? '')),
        'queue' => trim((string) ($_GET['queue'] ?? '')),
        'sort' => trim((string) ($_GET['sort'] ?? 'id_asc')),
    ];

    if ($action === 'export_csv') {
        $rows = $service->getApplications($filters);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="recruiter-dashboard-export.csv"');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'wb');
        if ($out !== false) {
            $cols = ['application_id', 'applicant_role', 'raw_status', 'current_state', 'recruiter_label', 'submitted_date_label', 'reviewer_role', 'is_synthetic'];
            fputcsv($out, $cols, ',', '"', '\\');
            foreach ($rows as $r) {
                fputcsv($out, array_map(static fn (string $c): string => Helpers::csvSafe($r[$c] ?? ''), $cols), ',', '"', '\\');
            }
            fclose($out);
        }
        exit;
    }

    if ($action === 'export_json') {
        $rows = $service->getApplications($filters);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="recruiter-dashboard-export.json"');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(['ok' => true, 'count' => count($rows), 'is_synthetic' => true, 'data' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    Helpers::jsonResponse([
        'ok' => true,
        'summary' => $service->getSummaryCounts(),
        'data' => $service->getApplications($filters),
    ]);
} catch (Throwable $e) {
    Helpers::jsonResponse(['ok' => false, 'code' => 'SERVER_ERROR', 'message' => $e->getMessage()], 500);
}
