<?php

declare(strict_types=1);

namespace App\Tools;

use App\Database\Connection;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;

/**
 * MCP tools for reading activity logs from spatie/laravel-activitylog.
 */
class ActivityTools
{
    /**
     * Returns recent activity log entries, optionally filtered by user.
     *
     * @param int      $limit  Number of entries to return (max 200)
     * @param int|null $userId Filter by causer (user) ID
     * @return array List of activity log entries
     */
    #[McpTool(name: 'get_activities')]
    public function getActivities(
        #[Schema(minimum: 1, maximum: 200)]
        int $limit = 50,
        ?int $userId = null
    ): array {
        $pdo = Connection::get();

        $sql = 'SELECT
                    al.id,
                    al.log_name,
                    al.description,
                    al.subject_type,
                    al.subject_id,
                    al.causer_type,
                    al.causer_id,
                    al.properties,
                    al.created_at,
                    u.name AS causer_name,
                    u.email AS causer_email
                FROM activity_log al
                LEFT JOIN users u ON u.id = al.causer_id AND al.causer_type = :causer_type';

        $params = [':causer_type' => 'App\\Models\\User'];

        if ($userId !== null) {
            $sql .= ' WHERE al.causer_id = :user_id';
            $params[':user_id'] = $userId;
        }

        $sql .= ' ORDER BY al.created_at DESC LIMIT :limit';
        $params[':limit'] = $limit;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return array_map(function (array $row): array {
            if ($row['properties'] !== null) {
                $decoded = json_decode($row['properties'], true);
                $row['properties'] = $decoded ?? $row['properties'];
            }
            return $row;
        }, $rows);
    }

    /**
     * Returns application statistics: user counts by role and recent activity summary.
     *
     * @return array Stats object with user_stats and activity_summary
     */
    #[McpTool(name: 'get_stats')]
    public function getStats(): array
    {
        $pdo = Connection::get();

        // User stats
        $totalStmt = $pdo->query('SELECT COUNT(*) FROM users');
        $total     = (int) $totalStmt->fetchColumn();

        $roleStmt = $pdo->prepare(
            'SELECT r.name AS role, COUNT(mhr.model_id) AS count
             FROM roles r
             LEFT JOIN model_has_roles mhr ON mhr.role_id = r.id AND mhr.model_type = :model_type
             GROUP BY r.name
             ORDER BY r.name'
        );
        $roleStmt->execute([':model_type' => 'App\\Models\\User']);
        $byRole = $roleStmt->fetchAll();

        // Activity stats (last 7 days)
        $actStmt = $pdo->query(
            "SELECT
                COUNT(*) AS total_activities,
                COUNT(DISTINCT causer_id) AS active_users,
                COUNT(*) FILTER (WHERE created_at >= NOW() - INTERVAL '24 hours') AS last_24h,
                COUNT(*) FILTER (WHERE created_at >= NOW() - INTERVAL '7 days')  AS last_7d
             FROM activity_log"
        );
        $actStats = $actStmt->fetch();

        // Top 5 most active users
        $topStmt = $pdo->prepare(
            'SELECT u.id, u.name, u.email, COUNT(al.id) AS activity_count
             FROM users u
             INNER JOIN activity_log al ON al.causer_id = u.id AND al.causer_type = :causer_type
             GROUP BY u.id, u.name, u.email
             ORDER BY activity_count DESC
             LIMIT 5'
        );
        $topStmt->execute([':causer_type' => 'App\\Models\\User']);
        $topUsers = $topStmt->fetchAll();

        return [
            'user_stats' => [
                'total'    => $total,
                'by_role'  => $byRole,
            ],
            'activity_stats' => [
                'total_activities' => (int) $actStats['total_activities'],
                'active_users'     => (int) $actStats['active_users'],
                'last_24h'         => (int) $actStats['last_24h'],
                'last_7d'          => (int) $actStats['last_7d'],
            ],
            'top_active_users' => $topUsers,
        ];
    }
}
