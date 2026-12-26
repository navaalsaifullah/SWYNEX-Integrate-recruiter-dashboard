<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/bootstrap.php';

use RecruiterDashboard\DashboardService;
use RecruiterDashboard\Database;
use RecruiterDashboard\Helpers;
use RecruiterDashboard\WorkflowEngine;

$pdo = Database::connect();
$service = new DashboardService($pdo);
$engine = new WorkflowEngine($pdo);
$dbVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

$results = [];
$record = static function (string $id, string $case, string $expected, string $observed, bool $pass, string $evidence) use (&$results): void {
    $results[] = [
        'test_id' => $id,
        'test_case' => $case,
        'expected' => $expected,
        'observed' => $observed,
        'pass_fail' => $pass ? 'PASS' : 'FAIL',
        'evidence' => $evidence,
    ];
};

// T01: Normal input (dashboard summary + status filters match practice-data.csv)
$summary = $service->getSummaryCounts();
$pendingRows = $service->getApplications(['status' => 'pending']);
$openRows = $service->getApplications(['status' => 'open']);
$closedRows = $service->getApplications(['status' => 'closed']);
$needsReview = $service->getApplications(['queue' => 'needs_review']);
$passT01 = $summary['total'] === 24
    && count($pendingRows) === 10
    && count($openRows) === 9
    && count($closedRows) === 5
    && count($needsReview) === 12;
$record(
    'T01',
    'Normal input',
    'Dashboard loads 24 records with pending=10, open=9, closed=5, and needs_review=12.',
    sprintf('total=%d; pending=%d; open=%d; closed=%d; needs_review=%d', $summary['total'], count($pendingRows), count($openRows), count($closedRows), count($needsReview)),
    $passT01,
    'DashboardService::getSummaryCounts() + getApplications() filters'
);

// T02: Missing or empty input (no-match search + blank review inputs + blank reject reason)
$emptySearch = $service->getApplications(['search' => 'APPLICATION-9999']);
$missingRecord = $service->getApplication('APPLICATION-9999');
$blankMove = $engine->evaluate('', 'under_review', 'recruiter');
$blankReason = $engine->evaluate('APPLICATION-0001', 'rejected', 'recruiter', '');
$passT02 = $emptySearch === []
    && $missingRecord === null
    && $blankMove['code'] === 'MISSING_INPUT'
    && $blankReason['code'] === 'REASON_REQUIRED';
$record(
    'T02',
    'Missing or empty input',
    'Unknown search returns 0 rows, unknown ID returns null, blank review fields return MISSING_INPUT, blank reject reason returns REASON_REQUIRED.',
    sprintf('empty_search=%d; missing_id=%s; blank_move=%s; blank_reject=%s', count($emptySearch), $missingRecord === null ? 'null' : 'found', $blankMove['code'], $blankReason['code']),
    $passT02,
    'Empty states and missing-reason guards handled without errors'
);

// T03: Constraint violation (viewer blocked, terminal state blocked, stage skip blocked)
$viewerBlock = $engine->evaluate('APPLICATION-0002', 'under_review', 'viewer');
$terminalBlock = $engine->evaluate('APPLICATION-0004', 'hired', 'recruiter');
$skipBlock = $engine->evaluate('APPLICATION-0001', 'hired', 'recruiter');
$passT03 = !$viewerBlock['allowed'] && $viewerBlock['code'] === 'UNAUTHORIZED_ROLE'
    && !$terminalBlock['allowed'] && $terminalBlock['code'] === 'TERMINAL_STATE'
    && !$skipBlock['allowed'] && $skipBlock['code'] === 'INVALID_TRANSITION';
$record(
    'T03',
    'Constraint violation',
    'Read-only viewer is denied (UNAUTHORIZED_ROLE), closed record rejects move (TERMINAL_STATE), stage skip rejected (INVALID_TRANSITION).',
    sprintf('viewer=%s; terminal=%s; skip=%s', $viewerBlock['code'], $terminalBlock['code'], $skipBlock['code']),
    $passT03,
    'Checked APPLICATION-0002, APPLICATION-0004, and APPLICATION-0001 via WorkflowEngine::evaluate()'
);

// T04: Combined multi-filter check (status=open + reviewer_role=recruiter)
$combined = $service->getApplications(['status' => 'open', 'reviewer_role' => 'recruiter']);
$readOnly = $service->getApplications(['queue' => 'read_only']);
$passT04 = count($combined) === 6 && count($readOnly) === 9;
$record(
    'T04',
    'Combined filters and read-only queue',
    'status=open + reviewer_role=recruiter returns 6 rows; read_only queue returns 9 rows.',
    sprintf('open_recruiter=%d; read_only=%d', count($combined), count($readOnly)),
    $passT04,
    'Matches practice-data.csv row counts'
);

// T05: Sorting & review queue neighbors
$sortedDesc = $service->getApplications(['sort' => 'id_desc']);
$neighbors = $service->getNeighbors('APPLICATION-0002');
$passT05 = ($sortedDesc[0]['application_id'] ?? '') === 'APPLICATION-0024'
    && $neighbors['prev'] === 'APPLICATION-0001'
    && $neighbors['next'] === 'APPLICATION-0003'
    && $neighbors['position'] === 2;
$record(
    'T05',
    'Sorting and prev/next navigation',
    'id_desc starts with APPLICATION-0024; neighbors of APPLICATION-0002 are 0001 and 0003.',
    sprintf('first_desc=%s; prev=%s; next=%s; pos=%d/%d', (string) ($sortedDesc[0]['application_id'] ?? ''), (string) $neighbors['prev'], (string) $neighbors['next'], $neighbors['position'], $neighbors['total']),
    $passT05,
    'DashboardService::getApplications(sort=id_desc) + getNeighbors()'
);

// T06: Live review transition & clean rollback
$beforeState = (string) $pdo->query("SELECT current_state FROM applications WHERE application_id = 'APPLICATION-0001'")->fetchColumn();
$auditBefore = (int) $pdo->query('SELECT COUNT(*) FROM application_audit_log')->fetchColumn();
$move = $engine->transition('APPLICATION-0001', 'under_review', 'recruiter', 'Validation review test');
$afterState = (string) $pdo->query("SELECT current_state FROM applications WHERE application_id = 'APPLICATION-0001'")->fetchColumn();
$auditAfter = (int) $pdo->query('SELECT COUNT(*) FROM application_audit_log')->fetchColumn();

// Restore clean seed state
$pdo->prepare("UPDATE applications SET current_state = :st, raw_status = 'pending' WHERE application_id = 'APPLICATION-0001'")
    ->execute([':st' => $beforeState]);
if ($move['audit_id'] !== null) {
    $pdo->prepare('DELETE FROM application_audit_log WHERE id = :aid')->execute([':aid' => $move['audit_id']]);
}

$passT06 = $move['ok'] && $afterState === 'under_review' && $auditAfter === ($auditBefore + 1);
$record(
    'T06',
    'Recruiter review action and audit log',
    'Recruiter moves APPLICATION-0001 submitted->under_review and writes 1 audit row.',
    sprintf('ok=%s; state:%s->%s; audit:%d->%d (restored)', $move['ok'] ? 'true' : 'false', $beforeState, $afterState, $auditBefore, $auditAfter),
    $passT06,
    'WorkflowEngine::transition() verified then restored'
);

// Write output artifacts
file_put_contents(
    DASHBOARD_ROOT . '/data/output/dashboard-summary.json',
    json_encode([
        'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        'is_synthetic' => true,
        'summary' => $summary,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
);

$exportFile = DASHBOARD_ROOT . '/data/output/filtered-export.csv';
$efh = fopen($exportFile, 'wb');
if ($efh !== false) {
    $cols = ['application_id', 'applicant_role', 'raw_status', 'current_state', 'recruiter_label', 'submitted_date_label', 'reviewer_role', 'is_synthetic'];
    fputcsv($efh, $cols, ',', '"', '\\');
    foreach ($needsReview as $r) {
        fputcsv($efh, array_map(static fn (string $c): string => Helpers::csvSafe($r[$c] ?? ''), $cols), ',', '"', '\\');
    }
    fclose($efh);
}

$csvFile = DASHBOARD_ROOT . '/validation/validation-results.csv';
$cfh = fopen($csvFile, 'wb');
if ($cfh !== false) {
    fputcsv($cfh, ['test_id', 'test_case', 'expected', 'observed', 'pass_fail', 'evidence'], ',', '"', '\\');
    foreach ($results as $r) {
        fputcsv($cfh, [$r['test_id'], $r['test_case'], $r['expected'], $r['observed'], $r['pass_fail'], $r['evidence']], ',', '"', '\\');
    }
    fclose($cfh);
}

$passed = count(array_filter($results, static fn (array $r): bool => $r['pass_fail'] === 'PASS'));
$failed = count($results) - $passed;
$report = [
    'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'php_version' => PHP_VERSION,
    'db_version' => $dbVersion,
    'total' => count($results),
    'passed' => $passed,
    'failed' => $failed,
    'results' => $results,
];
file_put_contents(
    DASHBOARD_ROOT . '/validation/validation-evidence.json',
    json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"
);

echo "Recruiter Dashboard Validation Results\n";
echo "======================================\n";
echo "Runtime: PHP " . PHP_VERSION . " / {$dbVersion}\n";
echo "Summary: {$passed}/" . count($results) . " PASSED ({$failed} failed)\n\n";
foreach ($results as $r) {
    printf("[%s] %s - %s\n", $r['pass_fail'], $r['test_id'], $r['test_case']);
    echo "       {$r['observed']}\n";
}

exit($failed === 0 ? 0 : 1);
