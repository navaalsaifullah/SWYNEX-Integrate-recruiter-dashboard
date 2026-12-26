<?php

declare(strict_types=1);

$activeNav = 'review';
$appId = trim((string) ($_GET['id'] ?? 'APPLICATION-0001'));
$pageTitle = 'Review · ' . $appId;
require_once __DIR__ . '/includes/header.php';

use RecruiterDashboard\Helpers;

$app = $service?->getApplication($appId);
$neighbors = $service?->getNeighbors($appId) ?? ['prev' => null, 'next' => null, 'position' => 0, 'total' => 0];
$roles = $service?->getRoles() ?? [];
$states = $service?->getStates() ?? [];
$outgoing = ($app !== null && $service !== null) ? $service->getOutgoingTransitions((string) $app['current_state']) : [];
$history = ($service !== null) ? $service->getHistory($appId, 40) : [];

$path = ['draft', 'submitted', 'under_review', 'shortlisted', 'interview', 'offer', 'hired'];
$stateLookup = [];
foreach ($states as $s) {
    $stateLookup[(string) $s['state_code']] = $s;
}
$currentState = (string) ($app['current_state'] ?? '');
$currentIdx = array_search($currentState, $path, true);
$isOtherTerminal = $app !== null && (int) $app['is_terminal'] === 1 && $currentState !== 'hired';
?>

<div class="review-nav">
    <a href="index.php" class="btn btn-secondary btn-sm">← Back to Dashboard</a>
    <div style="display:flex; align-items:center; gap:8px;">
        <?php if ($neighbors['total'] > 0): ?>
            <span class="muted" style="font-size:12.5px;">Record <?= $neighbors['position'] ?> of <?= $neighbors['total'] ?></span>
        <?php endif; ?>
        <?php if ($neighbors['prev'] !== null): ?>
            <a href="review.php?id=<?= urlencode($neighbors['prev']) ?>" class="btn btn-secondary btn-sm">← Prev</a>
        <?php endif; ?>
        <?php if ($neighbors['next'] !== null): ?>
            <a href="review.php?id=<?= urlencode($neighbors['next']) ?>" class="btn btn-secondary btn-sm">Next →</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($app === null): ?>
    <div class="alert alert-error">
        Application <code><?= Helpers::e($appId) ?></code> was not found. <a href="index.php">Return to dashboard</a>.
    </div>
<?php else: ?>
<div class="review-grid">
    <!-- Left column: record details, progress, and audit history -->
    <div>
        <section class="card">
            <div class="card-head">
                <div>
                    <h2 class="card-title mono" style="font-size:19px;"><?= Helpers::e($app['application_id']) ?></h2>
                    <p class="card-sub">Source: <code><?= Helpers::e($app['data_source']) ?></code></p>
                </div>
                <span class="badge <?= Helpers::badgeClass((string) $app['badge_color']) ?>" style="font-size:12.5px; padding:5px 12px;">
                    <?= Helpers::e($app['recruiter_label']) ?>
                </span>
            </div>

            <div class="stepper">
                <?php foreach ($path as $i => $code): ?>
                    <?php
                    $meta = $stateLookup[$code] ?? ['recruiter_label' => $code];
                    $cls = 'step';
                    if ($currentIdx !== false) {
                        if ($i < $currentIdx) {
                            $cls .= ' done';
                        } elseif ($i === $currentIdx) {
                            $cls .= ' current';
                        }
                    }
                    ?>
                    <div class="<?= $cls ?>"><?= Helpers::e($meta['recruiter_label']) ?></div>
                    <?php if ($i < count($path) - 1): ?><span class="step-sep">→</span><?php endif; ?>
                <?php endforeach; ?>
                <?php if ($isOtherTerminal): ?>
                    <span class="step-sep">·</span>
                    <div class="step terminal"><?= Helpers::e($app['recruiter_label']) ?></div>
                <?php endif; ?>
            </div>

            <div class="meta-grid">
                <div class="meta-item">
                    <div class="meta-label">application_id</div>
                    <div class="meta-val mono"><?= Helpers::e($app['application_id']) ?></div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">role</div>
                    <div class="meta-val"><span class="role-chip"><?= Helpers::e($app['applicant_role']) ?></span></div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">status (raw)</div>
                    <div class="meta-val"><code><?= Helpers::e($app['raw_status']) ?></code></div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">reviewer_role</div>
                    <div class="meta-val">
                        <span class="role-chip <?= $app['reviewer_role'] === 'viewer' ? 'readonly' : '' ?>">
                            <?= Helpers::e($app['reviewer_role']) ?>
                        </span>
                    </div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">submitted_date</div>
                    <div class="meta-val">
                        <?= Helpers::e($app['submitted_date_label']) ?>
                        <?php if ($app['submitted_at'] === null): ?>
                            <div class="muted" style="font-size:11px; font-weight:400;">Placeholder label (not an ISO date)</div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">Candidate sees</div>
                    <div class="meta-val"><?= Helpers::e($app['candidate_label']) ?></div>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <div>
                    <h2 class="card-title">Review History</h2>
                    <p class="card-sub">Every allowed update and blocked attempt for this record.</p>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Move</th>
                            <th>Role</th>
                            <th>Outcome</th>
                            <th>Reason</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($history as $h): ?>
                        <tr>
                            <td class="mono"><?= Helpers::e($h['from_state'] ?? 'import') ?> → <?= Helpers::e($h['to_state']) ?></td>
                            <td><span class="role-chip"><?= Helpers::e($h['actor_role']) ?></span></td>
                            <td>
                                <span class="badge <?= $h['outcome'] === 'ALLOWED' ? 'badge-allowed' : 'badge-denied' ?>">
                                    <?= Helpers::e($h['outcome']) ?>
                                </span>
                            </td>
                            <td class="muted"><?= Helpers::e($h['reason']) ?></td>
                            <td class="mono muted" style="font-size:11.5px;"><?= Helpers::e($h['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <!-- Right column: review decision controls -->
    <aside class="card" style="position:sticky; top:20px;">
        <h2 class="card-title">Review Decision</h2>
        <p class="card-sub" style="margin-bottom:12px;">Choose who is acting, add a note if needed, and update the status.</p>

        <?php if ($app['reviewer_role'] === 'viewer'): ?>
            <div class="alert alert-info">
                This record is assigned to <code>viewer</code> (read-only). Switch the role below to <code>recruiter</code> to review it.
            </div>
        <?php endif; ?>

        <div id="review-feedback" class="alert" hidden></div>

        <div class="field" style="margin-bottom:12px;">
            <label for="actor_role">Act as role</label>
            <select id="actor_role">
                <?php foreach ($roles as $r): ?>
                    <option value="<?= Helpers::e($r['role_code']) ?>" <?= $r['role_code'] === $app['reviewer_role'] ? 'selected' : '' ?>>
                        <?= Helpers::e($r['role_code']) ?> — <?= Helpers::e($r['display_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field" style="margin-bottom:12px;">
            <label for="review_reason">Review note / reason (required to reject or reopen)</label>
            <textarea id="review_reason" rows="2" placeholder="Write a short note..."></textarea>
        </div>

        <div style="font-size:12px; font-weight:700; color:var(--text-soft); text-transform:uppercase;">Allowed Next Steps</div>
        <?php if ($outgoing === []): ?>
            <div class="alert alert-info" style="margin-top:8px;">
                This application is in a closed state (<code><?= Helpers::e($currentState) ?></code>). No further moves are allowed.
            </div>
        <?php else: ?>
            <div class="quick-actions">
                <?php foreach ($outgoing as $tr): ?>
                    <?php
                    $isReject = $tr['to_state'] === 'rejected';
                    $isHire = $tr['to_state'] === 'hired';
                    $btnClass = $isReject ? 'btn-danger' : ($isHire ? 'btn-success' : 'btn-primary');
                    ?>
                    <div class="action-row">
                        <div>
                            <div style="font-weight:700; font-size:13px;"><?= Helpers::e($tr['to_label']) ?></div>
                            <div class="muted" style="font-size:11.5px;">
                                Allowed: <?= Helpers::e(implode(', ', $tr['allowed_roles'])) ?>
                                <?= $tr['requires_reason'] ? '· Reason required' : '' ?>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="btn <?= $btnClass ?> btn-sm"
                            data-quick-state="<?= Helpers::e($tr['to_state']) ?>"
                            data-app-id="<?= Helpers::e($app['application_id']) ?>"
                            data-requires-reason="<?= $tr['requires_reason'] ? '1' : '0' ?>"
                        >
                            Move
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <hr style="border:0; border-top:1px solid var(--border); margin:16px 0;">

        <details>
            <summary style="cursor:pointer; font-size:12.5px; font-weight:600; color:var(--text-muted);">Test any move (including blocked rules)</summary>
            <form id="custom-review-form" data-app-id="<?= Helpers::e($app['application_id']) ?>" style="margin-top:10px;">
                <div class="field" style="margin-bottom:8px;">
                    <label for="custom_state">Target state</label>
                    <select id="custom_state" name="to_state">
                        <?php foreach ($states as $s): ?>
                            <?php if ($s['state_code'] === $currentState) { continue; } ?>
                            <option value="<?= Helpers::e($s['state_code']) ?>"><?= Helpers::e($s['state_code']) ?> — <?= Helpers::e($s['recruiter_label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm" style="width:100%;">Submit Custom Move</button>
            </form>
        </details>
    </aside>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
