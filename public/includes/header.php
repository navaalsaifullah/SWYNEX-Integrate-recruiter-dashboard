<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

use RecruiterDashboard\DashboardService;
use RecruiterDashboard\Database;
use RecruiterDashboard\Helpers;

$pageTitle = $pageTitle ?? 'Recruiter Dashboard';
$activeNav = $activeNav ?? 'dashboard';
$csrfToken = Helpers::csrfToken();

$dbError = null;
$pdo = null;
$service = null;

try {
    $pdo = Database::connect();
    $service = new DashboardService($pdo);
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Helpers::e($pageTitle) ?> · SWYNEX Portal</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body data-csrf="<?= Helpers::e($csrfToken) ?>">
<div class="shell">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark">SW</div>
            <div>
                <div class="brand-title">SWYNEX Portal</div>
                <div class="brand-sub">Recruiter Workspace</div>
            </div>
        </div>

        <nav class="nav">
            <a href="index.php" class="nav-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
            <a href="index.php?queue=needs_review" class="nav-link <?= $activeNav === 'needs_review' ? 'active' : '' ?>">Needs Review</a>
            <a href="index.php?queue=read_only" class="nav-link <?= $activeNav === 'read_only' ? 'active' : '' ?>">Read-Only Queue</a>
            <a href="review.php?id=APPLICATION-0001" class="nav-link <?= $activeNav === 'review' ? 'active' : '' ?>">Review Screen</a>
        </nav>

        <div class="sidebar-footer">
            <div class="synthetic-tag">Sample data is synthetic</div>
        </div>
    </aside>

    <main class="main">
        <header class="topbar">
            <div>
                <h1><?= Helpers::e($pageTitle) ?></h1>
                <p class="subtitle">Recruitment Portal</p>
            </div>
            <div class="topbar-right">
                <span class="pill-soft">Synthetic</span>
            </div>
        </header>

        <?php if ($dbError !== null): ?>
            <div class="alert alert-error">
                <strong>Database unavailable:</strong> <?= Helpers::e($dbError) ?>
                <div style="margin-top:4px; font-size:12.5px;">Start MySQL/MariaDB and run <code>php scripts/setup_db.php</code>.</div>
            </div>
        <?php endif; ?>
