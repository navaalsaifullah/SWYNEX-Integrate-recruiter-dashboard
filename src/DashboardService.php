<?php

declare(strict_types=1);

namespace RecruiterDashboard;

use PDO;

final class DashboardService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, int> */
    public function getSummaryCounts(): array
    {
        $row = $this->pdo->query(
            'SELECT
                COUNT(*) AS total,
                SUM(raw_status = "pending") AS pending_count,
                SUM(raw_status = "open") AS open_count,
                SUM(raw_status = "closed") AS closed_count,
                SUM(reviewer_role = "recruiter" AND raw_status <> "closed") AS needs_review,
                SUM(reviewer_role = "viewer") AS read_only
             FROM applications'
        )->fetch() ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'pending' => (int) ($row['pending_count'] ?? 0),
            'open' => (int) ($row['open_count'] ?? 0),
            'closed' => (int) ($row['closed_count'] ?? 0),
            'needs_review' => (int) ($row['needs_review'] ?? 0),
            'read_only' => (int) ($row['read_only'] ?? 0),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function getStates(): array
    {
        return $this->pdo->query('SELECT * FROM vw_state_summary')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function getRoles(): array
    {
        return $this->pdo->query(
            'SELECT role_code, display_name, perspective, can_submit, can_review, can_transition, description
             FROM workflow_roles
             ORDER BY FIELD(role_code, "recruiter", "viewer", "owner", "agent", "requester", "admin")'
        )->fetchAll();
    }

    /**
     * Filter, sort, and return applications for the recruiter dashboard.
     *
     * @param array{search?: string, status?: string, state?: string, role?: string, reviewer_role?: string, queue?: string, sort?: string} $filters
     * @return list<array<string, mixed>>
     */
    public function getApplications(array $filters = []): array
    {
        $clauses = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $clauses[] = 'application_id LIKE :search';
            $params[':search'] = '%' . $search . '%';
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if (in_array($status, ['pending', 'open', 'closed'], true)) {
            $clauses[] = 'raw_status = :status';
            $params[':status'] = $status;
        }

        $state = strtolower(trim((string) ($filters['state'] ?? '')));
        if ($state !== '') {
            $clauses[] = 'current_state = :state';
            $params[':state'] = $state;
        }

        $role = strtolower(trim((string) ($filters['role'] ?? '')));
        if (in_array($role, ['owner', 'agent', 'requester'], true)) {
            $clauses[] = 'applicant_role = :role';
            $params[':role'] = $role;
        }

        $reviewer = strtolower(trim((string) ($filters['reviewer_role'] ?? '')));
        if (in_array($reviewer, ['recruiter', 'viewer'], true)) {
            $clauses[] = 'reviewer_role = :reviewer_role';
            $params[':reviewer_role'] = $reviewer;
        }

        $queue = strtolower(trim((string) ($filters['queue'] ?? '')));
        if ($queue === 'needs_review') {
            $clauses[] = 'reviewer_role = "recruiter" AND raw_status <> "closed"';
        } elseif ($queue === 'read_only') {
            $clauses[] = 'reviewer_role = "viewer"';
        }

        $orderBy = match ($filters['sort'] ?? 'id_asc') {
            'id_desc' => 'application_id DESC',
            'seq_asc' => 'submitted_day_seq ASC, application_id ASC',
            'seq_desc' => 'submitted_day_seq DESC, application_id ASC',
            'status_asc' => 'FIELD(raw_status, "pending", "open", "closed"), application_id ASC',
            'updated_desc' => 'updated_at DESC, application_id ASC',
            default => 'application_id ASC',
        };

        $sql = 'SELECT * FROM vw_application_workflow';
        if ($clauses !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $clauses);
        }
        $sql .= " ORDER BY {$orderBy}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function getApplication(string $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM vw_application_workflow WHERE application_id = :id LIMIT 1');
        $stmt->execute([':id' => trim($id)]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Find previous and next IDs so recruiters can step through the queue smoothly.
     *
     * @return array{prev: string|null, next: string|null, position: int, total: int}
     */
    public function getNeighbors(string $id): array
    {
        /** @var list<string> $ids */
        $ids = array_map('strval', $this->pdo->query('SELECT application_id FROM applications ORDER BY application_id ASC')->fetchAll(PDO::FETCH_COLUMN));
        $idx = array_search(trim($id), $ids, true);

        if ($idx === false) {
            return ['prev' => null, 'next' => null, 'position' => 0, 'total' => count($ids)];
        }

        return [
            'prev' => $idx > 0 ? $ids[$idx - 1] : null,
            'next' => $idx < count($ids) - 1 ? $ids[$idx + 1] : null,
            'position' => $idx + 1,
            'total' => count($ids),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function getOutgoingTransitions(string $fromState): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT wt.to_state, ts.recruiter_label AS to_label, ts.badge_color AS to_color,
                    wt.action_name, wt.requires_reason, wt.notes,
                    GROUP_CONCAT(wtp.role_code ORDER BY wtp.role_code SEPARATOR ",") AS allowed_roles_csv
             FROM workflow_transitions wt
             INNER JOIN workflow_states ts ON ts.state_code = wt.to_state
             LEFT JOIN workflow_transition_permissions wtp ON wtp.transition_id = wt.id
             WHERE wt.from_state = :from_state
             GROUP BY wt.id, wt.to_state, ts.recruiter_label, ts.badge_color, wt.action_name, wt.requires_reason, wt.notes
             ORDER BY ts.sort_order ASC'
        );
        $stmt->execute([':from_state' => $fromState]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $trimRole = trim(?, " \t\n\r\0\x0B");
            $r['allowed_roles'] = array_values(array_filter(array_map($trimRole, explode(',', (string) ($r['allowed_roles_csv'] ?? '')))));
            $r['requires_reason'] = (int) $r['requires_reason'] === 1;
            unset($r['allowed_roles_csv']);
        }
        unset($r);

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function getHistory(?string $applicationId = null, int $limit = 30): array
    {
        $limit = clamp($limit, 1, 200);
        if ($applicationId !== null && trim($applicationId) !== '') {
            $stmt = $this->pdo->prepare(
                "SELECT id, application_id, from_state, to_state, actor_role, action_name, outcome, reason, created_at
                 FROM application_audit_log
                 WHERE application_id = :id
                 ORDER BY id DESC
                 LIMIT {$limit}"
            );
            $stmt->execute([':id' => trim($applicationId)]);
            return $stmt->fetchAll();
        }

        return $this->pdo->query(
            "SELECT id, application_id, from_state, to_state, actor_role, action_name, outcome, reason, created_at
             FROM application_audit_log
             ORDER BY id DESC
             LIMIT {$limit}"
        )->fetchAll();
    }
}
