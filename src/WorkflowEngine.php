<?php

declare(strict_types=1);

namespace RecruiterDashboard;

use PDO;
use Throwable;

final class WorkflowEngine
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{allowed: bool, code: string, http_status: int, message: string, action_name: string, from_state: string|null, to_state: string, requires_reason: bool, allowed_roles: list<string>}
     */
    public function evaluate(string $applicationId, string $toState, string $actorRole, string $reason = ''): array
    {
        $appId = trim($applicationId);
        $target = strtolower(trim($toState));
        $role = strtolower(trim($actorRole));
        $cleanReason = trim($reason);

        if ($appId === '' || $target === '' || $role === '') {
            return $this->res(false, 'MISSING_INPUT', 422, 'Application ID, target state, and role are required.', 'unknown', null, $target);
        }

        $roleStmt = $this->pdo->prepare('SELECT role_code FROM workflow_roles WHERE role_code = :role LIMIT 1');
        $roleStmt->execute([':role' => $role]);
        if ($roleStmt->fetchColumn() === false) {
            return $this->res(false, 'INVALID_ROLE', 422, "Unknown role '{$role}'.", 'unknown', null, $target);
        }

        $stateStmt = $this->pdo->prepare('SELECT state_code FROM workflow_states WHERE state_code = :st LIMIT 1');
        $stateStmt->execute([':st' => $target]);
        if ($stateStmt->fetchColumn() === false) {
            return $this->res(false, 'INVALID_STATE', 422, "Unknown target state '{$target}'.", 'unknown', null, $target);
        }

        $appStmt = $this->pdo->prepare(
            'SELECT a.current_state, ws.is_terminal
             FROM applications a
             INNER JOIN workflow_states ws ON ws.state_code = a.current_state
             WHERE a.application_id = :id
             LIMIT 1'
        );
        $appStmt->execute([':id' => $appId]);
        $app = $appStmt->fetch();
        if (!is_array($app)) {
            return $this->res(false, 'NOT_FOUND', 404, "Application '{$appId}' was not found.", 'unknown', null, $target);
        }

        $fromState = (string) $app['current_state'];
        $isTerminal = (int) $app['is_terminal'] === 1;

        if ($fromState === $target) {
            return $this->res(false, 'SELF_TRANSITION', 409, "Application is already in '{$fromState}'.", 'noop', $fromState, $target);
        }

        $trStmt = $this->pdo->prepare(
            'SELECT id, action_name, requires_reason
             FROM workflow_transitions
             WHERE from_state = :from_state AND to_state = :to_state
             LIMIT 1'
        );
        $trStmt->execute([':from_state' => $fromState, ':to_state' => $target]);
        $transition = $trStmt->fetch();

        if (!is_array($transition)) {
            $code = $isTerminal ? 'TERMINAL_STATE' : 'INVALID_TRANSITION';
            $msg = $isTerminal
                ? "State '{$fromState}' is closed; moving to '{$target}' is not allowed."
                : "Moving from '{$fromState}' straight to '{$target}' is not allowed.";
            return $this->res(false, $code, 409, $msg, 'blocked_transition', $fromState, $target);
        }

        $permStmt = $this->pdo->prepare('SELECT role_code FROM workflow_transition_permissions WHERE transition_id = :tid ORDER BY role_code');
        $permStmt->execute([':tid' => (int) $transition['id']]);
        /** @var list<string> $allowedRoles */
        $allowedRoles = array_map('strval', $permStmt->fetchAll(PDO::FETCH_COLUMN));
        $actionName = (string) $transition['action_name'];
        $requiresReason = (int) $transition['requires_reason'] === 1;

        if (!in_array($role, $allowedRoles, true)) {
            $list = $allowedRoles === [] ? 'none' : implode(', ', $allowedRoles);
            return $this->res(false, 'UNAUTHORIZED_ROLE', 403, "Role '{$role}' cannot do this move. Allowed roles: {$list}.", $actionName, $fromState, $target, $requiresReason, $allowedRoles);
        }

        if ($requiresReason && $cleanReason === '') {
            return $this->res(false, 'REASON_REQUIRED', 422, 'Please enter a reason before continuing.', $actionName, $fromState, $target, true, $allowedRoles);
        }

        return $this->res(true, 'ALLOWED', 200, "Updated {$fromState} -> {$target}.", $actionName, $fromState, $target, $requiresReason, $allowedRoles);
    }

    /**
     * @return array{ok: bool, code: string, http_status: int, message: string, from_state: string|null, to_state: string, audit_id: int|null, source: string}
     */
    public function transition(string $applicationId, string $toState, string $actorRole, string $reason = ''): array
    {
        $check = $this->evaluate($applicationId, $toState, $actorRole, $reason);

        if (!$check['allowed']) {
            $auditId = null;
            if (
                $check['from_state'] !== null
                && !in_array($check['code'], ['MISSING_INPUT', 'INVALID_ROLE', 'INVALID_STATE', 'NOT_FOUND'], true)
            ) {
                $auditId = $this->writeAudit(
                    trim($applicationId),
                    $check['from_state'],
                    $check['to_state'],
                    strtolower(trim($actorRole)),
                    $check['action_name'],
                    'DENIED',
                    $reason !== '' ? trim($reason) . " [{$check['code']}]" : $check['message']
                );
            }

            return [
                'ok' => false,
                'code' => $check['code'],
                'http_status' => $check['http_status'],
                'message' => $check['message'],
                'from_state' => $check['from_state'],
                'to_state' => $check['to_state'],
                'audit_id' => $auditId,
                'source' => 'mysql',
            ];
        }

        $bucketStmt = $this->pdo->prepare('SELECT raw_status_bucket FROM workflow_states WHERE state_code = :st LIMIT 1');
        $bucketStmt->execute([':st' => $check['to_state']]);
        $newBucket = (string) $bucketStmt->fetchColumn();

        $this->pdo->beginTransaction();
        try {
            $upd = $this->pdo->prepare(
                'UPDATE applications
                 SET current_state = :to_state, raw_status = :bucket
                 WHERE application_id = :id AND current_state = :from_state'
            );
            $upd->execute([
                ':to_state' => $check['to_state'],
                ':bucket' => $newBucket,
                ':id' => trim($applicationId),
                ':from_state' => $check['from_state'],
            ]);

            if ($upd->rowCount() !== 1) {
                $this->pdo->rollBack();
                return [
                    'ok' => false,
                    'code' => 'CONCURRENCY_CONFLICT',
                    'http_status' => 409,
                    'message' => 'This record changed while you were reviewing it. Refresh and try again.',
                    'from_state' => $check['from_state'],
                    'to_state' => $check['to_state'],
                    'audit_id' => null,
                    'source' => 'mysql',
                ];
            }

            $auditId = $this->writeAudit(
                trim($applicationId),
                $check['from_state'],
                $check['to_state'],
                strtolower(trim($actorRole)),
                $check['action_name'],
                'ALLOWED',
                trim($reason) !== '' ? trim($reason) : "Reviewed by {$actorRole}"
            );

            $this->pdo->commit();

            return [
                'ok' => true,
                'code' => 'ALLOWED',
                'http_status' => 200,
                'message' => "Moved {$applicationId} to {$check['to_state']}.",
                'from_state' => $check['from_state'],
                'to_state' => $check['to_state'],
                'audit_id' => $auditId,
                'source' => 'mysql',
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param list<string> $allowedRoles
     * @return array{allowed: bool, code: string, http_status: int, message: string, action_name: string, from_state: string|null, to_state: string, requires_reason: bool, allowed_roles: list<string>}
     */
    private function res(
        bool $allowed,
        string $code,
        int $httpStatus,
        string $message,
        string $actionName,
        ?string $fromState,
        string $toState,
        bool $requiresReason = false,
        array $allowedRoles = []
    ): array {
        return [
            'allowed' => $allowed,
            'code' => $code,
            'http_status' => $httpStatus,
            'message' => $message,
            'action_name' => $actionName,
            'from_state' => $fromState,
            'to_state' => $toState,
            'requires_reason' => $requiresReason,
            'allowed_roles' => $allowedRoles,
        ];
    }

    private function writeAudit(
        string $applicationId,
        ?string $fromState,
        string $toState,
        string $actorRole,
        string $actionName,
        string $outcome,
        string $reason
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO application_audit_log
                (application_id, from_state, to_state, actor_role, action_name, outcome, reason)
             VALUES
                (:app_id, :from_state, :to_state, :actor_role, :action_name, :outcome, :reason)'
        );
        $stmt->execute([
            ':app_id' => $applicationId,
            ':from_state' => $fromState,
            ':to_state' => $toState,
            ':actor_role' => $actorRole,
            ':action_name' => $actionName,
            ':outcome' => $outcome,
            ':reason' => mb_substr($reason, 0, 500),
        ]);
        return (int) $this->pdo->lastInsertId();
    }
}
