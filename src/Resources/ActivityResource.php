<?php

declare(strict_types=1);

namespace App\Resources;

use App\Database\Connection;
use Mcp\Capability\Attribute\McpResource;

/**
 * MCP resource exposing recent activity log entries.
 */
class ActivityResource
{
    /**
     * The 100 most recent activity log entries with causer information.
     */
    #[McpResource(
        uri: 'activity://recent',
        name: 'recent_activity',
        mimeType: 'application/json'
    )]
    public function recentActivity(): array
    {
        $pdo  = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT
                al.id,
                al.log_name,
                al.description,
                al.subject_type,
                al.subject_id,
                al.causer_id,
                al.properties,
                al.created_at,
                u.name  AS causer_name,
                u.email AS causer_email
             FROM activity_log al
             LEFT JOIN users u ON u.id = al.causer_id AND al.causer_type = :causer_type
             ORDER BY al.created_at DESC
             LIMIT 100'
        );
        $stmt->execute([':causer_type' => 'App\\Models\\User']);

        return array_map(function (array $row): array {
            if ($row['properties'] !== null) {
                $decoded = json_decode($row['properties'], true);
                $row['properties'] = $decoded ?? $row['properties'];
            }
            return $row;
        }, $stmt->fetchAll());
    }
}
