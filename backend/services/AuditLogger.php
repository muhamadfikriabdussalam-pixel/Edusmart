<?php

declare(strict_types=1);

namespace EduSmart\services;

use PDO;
use Throwable;

/**
 * Audit logger for sensitive actions; strips sensitive secret keys before persistence.
 */
final class AuditLogger
{
    private const SENSITIVE_KEYS = [
        'password',
        'new_password',
        'current_password',
        'password_hash',
        'token',
        'access_token',
        'refresh_token',
        'token_hash',
        'invitation_code',
        'recovery_token',
        'api_key',
        'secret',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string, mixed> $details
     */
    public function log(
        ?string $userId,
        string $action,
        ?string $entityType = null,
        ?string $entityId = null,
        array $details = [],
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        try {
            $sanitized = $this->sanitizeDetails($details);
            $stmt = $this->pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address, user_agent)
                VALUES (:user_id, :action, :entity_type, :entity_id, :details::jsonb, :ip_address, :user_agent)
            ");
            $stmt->execute([
                'user_id' => $userId,
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'details' => json_encode($sanitized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'ip_address' => filter_var($ipAddress, FILTER_VALIDATE_IP) ? $ipAddress : null,
                'user_agent' => $userAgent !== null && $userAgent !== '' ? mb_substr($userAgent, 0, 500) : null,
            ]);
        } catch (Throwable) {
            // Audit failure must never leak internal SQL details to the client.
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function sanitizeDetails(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = $this->sanitizeDetails($value);
                continue;
            }
            $clean[$key] = $value;
        }
        return $clean;
    }
}
