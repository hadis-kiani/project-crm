<?php
namespace App\Core;

class Audit
{
    public static function log(string $action, ?string $entity = null, ?int $entityId = null, ?array $meta = null, ?int $userId = null): void
    {
        try {
            $uid = $userId;
            if ($uid === null && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id'])) {
                $uid = (int)$_SESSION['user_id'];
            }
            $stmt = Database::pdo()->prepare(
                'INSERT INTO audit_logs (user_id, action, entity, entity_id, meta, ip) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $uid,
                $action,
                $entity,
                $entityId,
                $meta === null ? null : json_encode($meta, JSON_UNESCAPED_UNICODE),
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
        } catch (\Throwable $e) {
            // Audit must never break the main flow.
        }
    }
}
