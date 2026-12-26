<?php

declare(strict_types=1);

$filters = [
    'search' => trim((string) ($_GET['search'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
    'state' => trim((string) ($_GET['state'] ?? '')),
    'role' => trim((string) ($_GET['role'] ?? '')),
    'reviewer_role' => trim((string) ($_GET['reviewer_role'] ?? '')),
    'queue' => trim((string) ($_GET['queue'] ?? '')),
    'sort' => trim((string) ($_GET['sort'] ?? 'id_asc')),
];

$activeNav = match ($filters['queue']) {
    'needs_review' => 'needs_review',
    'read_only' => 'read_only',
    default => 'dashboard',
};

$pageTitle = match ($filters['queue']) {
    'needs_review' => 'Needs Review Queue',
    'read_only' => 'Read-Only Queue',
    default => 'Recruiter Dashboard',
};

require_once __DIR__ . '/includes/header.php';

use RecruiterDashboard\Helpers;

$counts = $service?->getSummaryCounts() ?? ['total' => 0, 'pending' => 0, 'open' => 0, 'closed' => 0, 'needs_review' => 0, 'read_only' => 0];
$states = $service?->getStates() ?? [];
$apps = $service?->getApplications($filters) ?? [];
$recent = $service?->getHistory(null, 8) ?? [];

$exportParams = array_filter([
    'action' => 'export_csv',
    'search' => $filters['search'],
    'status' => $filters['status'],
    'state' => $filters['state'],
    'role' => $filters['role'],
    'reviewer_role' => $filters['reviewer_role'],
    'queue' => $filters['queue'],
    'sort' => $filters['sort'],
], static fn (string $v): bool => $v !== '');
$exportCsvUrl = 'api.php?' . http_build_query($exportParams);
$exportJsonUrl = 'api.php?' . http_build_query(array_merge($exportParams, ['action' => 'export_json']));
?>

<section class="kpi-grid">
    <a class="kpi-card" href="index.php">
        <div class="kpi-label">All Applications</div>
        <div class="kpi-value"><?= $counts['total'] ?></div>
        <div class="kpi-note">Total synthetic rows</div>
    </a>
    <a class="kpi-card" href="index.php?queue=needs_review">
        <div class="kpi-label">Needs Review</div>
        <div class="kpi-value"><?= $counts['needs_review'] ?></div>
        <div class="kpi-note">Assigned to recruiter (active)</div>
    </a>
    <a class="kpi-card" href="index.php?status=open">
        <div class="kpi-label">Open</div>
        <div class="kpi-value"><?= $counts['open'] ?></div>
        <div class="kpi-note">In screening or interview</div>
    </a>
    <a class="kpi-card" href="index.php?status=closed">
        <div class="kpi-label">Closed</div>
        <div class="kpi-value"><?= $counts['closed'] ?></div>
        <div class="kpi-note">Hired, rejected, or archived</div>
    </a>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <h2 class="card-title">Applications (<?= count($apps) ?> shown)</h2>
            <p class="card-sub">Filter by status, workflow stage, role, or reviewer — click Review to take action.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="<?= Helpers::e($exportCsvUrl) ?>" class="btn btn-secondary btn-sm">Export CSV</a>
            <a href="<?= Helpers::e($exportJsonUrl) ?>" class="btn btn-secondary btn-sm">Export JSON</a>
        </div>
    </div>

    <!-- Clickable status & queue filter chips -->
    <div class="chip-row">
        <?php
        $chips = [
            ['label' => 'All', 'count' => $counts['total'], 'active' => $filters['status'] === '' && $filters['queue'] === '' && $filters['state'] === '', 'url' => 'index.php'],
            ['label' => 'Pending', 'count' => $counts['pending'], 'active' => $filters['status'] === 'pending' && $filters['queue'] === '', 'url' => 'index.php?status=pending'],
            ['label' => 'Open', 'count' => $counts['open'], 'active' => $filters['status'] === 'open' && $filters['queue'] === '', 'url' => 'index.php?status=open'],
            ['label' => 'Closed', 'count' => $counts['closed'], 'active' => $filters['status'] === 'closed' && $filters['queue'] === '', 'url' => 'index.php?status=closed'],
            ['label' => 'Needs Review', 'count' => $counts['needs_review'], 'active' => $filters['queue'] === 'needs_review', 'url' => 'index.php?queue=needs_review'],
            ['label' => 'Read-Only (Viewer)', 'count' => $counts['read_only'], 'active' => $filters['queue'] === 'read_only', 'url' => 'index.php?queue=read_only'],
        ];
        foreach ($chips as $c):
        ?>
            <a href="<?= Helpers::e($c['url']) ?>" class="chip <?= $c['active'] ? 'active' : '' ?>">
                <?= Helpers::e($c['label']) ?>
                <span class="chip-count"><?= $c['count'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Detailed filters -->
    <form method="get" id="filter-form" class="filter-bar">
        <?php if ($filters['queue'] !== ''): ?>
            <input type="hidden" name="queue" value="<?= Helpers::e($filters['queue']) ?>">
        <?php endif; ?>
        <div class="field">
            <label for="search">Search ID</label>
            <input type="search" id="search" name="search" value="<?= Helpers::e($filters['search']) ?>" placeholder="APPLICATION-0001">
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach (['pending', 'open', 'closed'] as $st): ?>
                    <option value="<?= $st ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="state">Stage</label>
            <select id="state" name="state">
                <option value="">All stages</option>
                <?php foreach ($states as $s): ?>
                    <option value="<?= Helpers::e($s['state_code']) ?>" <?= $filters['state'] === $s['state_code'] ? 'selected' : '' ?>>
                        <?= Helpers::e($s['recruiter_label']) ?> (<?= (int) $s['application_count'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="role">Role</label>
            <select id="role" name="role">
                <option value="">All roles</option>
                <?php foreach (['owner', 'agent', 'requester'] as $r): ?>
                    <option value="<?= $r ?>" <?= $filters['role'] === $r ? 'selected' : '' ?>><?= $r ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="reviewer_role">Reviewer</label>
            <select id="reviewer_role" name="reviewer_role">
                <option value="">All reviewers</option>
                <option value="recruiter" <?= $filters['reviewer_role'] === 'recruiter' ? 'selected' : '' ?>>recruiter</option>
                <option value="viewer" <?= $filters['reviewer_role'] === 'viewer' ? 'selected' : '' ?>>viewer</option>
            </select>
        </div>
        <div class="field">
            <label for="sort">Sort</label>
            <select id="sort" name="sort">
                <option value="id_asc" <?= $filters['sort'] === 'id_asc' ? 'selected' : '' ?>>ID (A–Z)</option>
                <option value="id_desc" <?= $filters['sort'] === 'id_desc' ? 'selected' : '' ?>>ID (Z–A)</option>
                <option value="seq_asc" <?= $filters['sort'] === 'seq_asc' ? 'selected' : '' ?>>Date Seq (1–5)</option>
                <option value="seq_desc" <?= $filters['sort'] === 'seq_desc' ? 'selected' : '' ?>>Date Seq (5–1)</option>
                <option value="status_asc" <?= $filters['sort'] === 'status_asc' ? 'selected' : '' ?>>Status</option>
                <option value="updated_desc" <?= $filters['sort'] === 'updated_desc' ? 'selected' : '' ?>>Recently Updated</option>
            </select>
        </div>
        <div style="display:flex; gap:6px;">
            <button type="submit" class="btn btn-primary btn-sm">Apply</button>
            <a href="index.php" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Application ID</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Stage (Recruiter View)</th>
                    <th>Submitted Date</th>
                    <th>Reviewer</th>
                    <th class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($apps === []): ?>
                <tr>
                    <td colspan="7" class="empty-state">
                        No applications match those filters. <a href="index.php">Clear filters</a>
                    </td>
                </tr>
            <?php endif; ?>
            <?php foreach ($apps as $app): ?>
                <tr>
                    <td class="mono">
                        <a href="review.php?id=<?= urlencode((string) $app['application_id']) ?>">
                            <strong><?= Helpers::e($app['application_id']) ?></strong>
                        </a>
                    </td>
                    <td><span class="role-chip"><?= Helpers::e($app['applicant_role']) ?></span></td>
                    <td><code><?= Helpers::e($app['raw_status']) ?></code></td>
                    <td>
                        <span class="badge <?= Helpers::badgeClass((string) $app['badge_color']) ?>">
                            <?= Helpers::e($app['recruiter_label']) ?>
                        </span>
                    </td>
                    <td class="muted"><?= Helpers::e($app['submitted_date_label']) ?></td>
                    <td>
                        <span class="role-chip <?= $app['reviewer_role'] === 'viewer' ? 'readonly' : '' ?>">
                            <?= Helpers::e($app['reviewer_role']) ?>
                        </span>
                    </td>
                    <td class="text-right">
                        <a href="review.php?id=<?= urlencode((string) $app['application_id']) ?>" class="btn <?= $app['reviewer_role'] === 'recruiter' && (int) $app['is_terminal'] === 0 ? 'btn-primary' : 'btn-secondary' ?> btn-sm">
                            Review →
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <h2 class="card-title">Recent Review Activity</h2>
            <p class="card-sub">Shows both allowed updates and blocked attempts.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Application</th>
                    <th>Move</th>
                    <th>Role</th>
                    <th>Outcome</th>
                    <th>Note</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($recent as $log): ?>
                <tr>
                    <td class="mono"><a href="review.php?id=<?= urlencode((string) $log['application_id']) ?>"><?= Helpers::e($log['application_id']) ?></a></td>
                    <td class="mono"><?= Helpers::e($log['from_state'] ?? 'import') ?> → <?= Helpers::e($log['to_state']) ?></td>
                    <td><span class="role-chip"><?= Helpers::e($log['actor_role']) ?></span></td>
                    <td>
                        <span class="badge <?= $log['outcome'] === 'ALLOWED' ? 'badge-allowed' : 'badge-denied' ?>">
                            <?= Helpers::e($log['outcome']) ?>
                        </span>
                    </td>
                    <td class="muted"><?= Helpers::e($log['reason']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
