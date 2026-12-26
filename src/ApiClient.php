<?php

declare(strict_types=1);

namespace RecruiterDashboard;

/**
 * Optional HTTP client for the Task 2 Application API.
 * Uses PHP stream contexts so it works even without ext-curl.
 */
final class ApiClient
{
    public function __construct(private readonly string $baseUrl)
    {
    }

    /**
     * Try sending a status update through the Task 2 API.
     * Returns null when the API URL is blank or unreachable so callers can fall back to direct MySQL.
     *
     * @return array{ok: bool, code: string, http_status: int, message: string, from_state: string|null, to_state: string, audit_id: int|null, source: string}|null
     */
    public function updateStatus(string $applicationId, string $toState, string $actorRole, string $reason): ?array
    {
        if ($this->baseUrl === '') {
            return null;
        }

        $url = $this->baseUrl . '/api/applications/' . rawurlencode(trim($applicationId)) . '/status';
        $payload = json_encode([
            'to_state' => $toState,
            'actor_role' => $actorRole,
            'reason' => $reason,
        ], JSON_THROW_ON_ERROR);

        $ctx = stream_context_create([
            'http' => [
                'method' => 'PATCH',
                'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content' => $payload,
                'ignore_errors' => true,
                'timeout' => 3,
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            return null;
        }

        $status = 0;
        $headers = http_get_last_response_headers();
        if (is_array($headers) && isset($headers[0]) && preg_match('/\s(\d{3})\s/', $headers[0], $m) === 1) {
            $status = (int) $m[1];
        }

        if ($status === 0 || $status >= 500) {
            return null;
        }

        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return null;
        }

        if (!empty($json['ok'])) {
            return [
                'ok' => true,
                'code' => 'ALLOWED',
                'http_status' => $status,
                'message' => (string) ($json['message'] ?? 'Status updated.'),
                'from_state' => isset($json['transition']['from_state']) ? (string) $json['transition']['from_state'] : null,
                'to_state' => (string) ($json['transition']['to_state'] ?? $toState),
                'audit_id' => isset($json['transition']['audit_id']) ? (int) $json['transition']['audit_id'] : null,
                'source' => 'task2_api',
            ];
        }

        return [
            'ok' => false,
            'code' => (string) ($json['error']['code'] ?? 'REJECTED'),
            'http_status' => $status,
            'message' => (string) ($json['error']['message'] ?? 'Status update rejected.'),
            'from_state' => isset($json['error']['details']['from_state']) ? (string) $json['error']['details']['from_state'] : null,
            'to_state' => (string) ($json['error']['details']['to_state'] ?? $toState),
            'audit_id' => isset($json['error']['details']['audit_id']) ? (int) $json['error']['details']['audit_id'] : null,
            'source' => 'task2_api',
        ];
    }
}
