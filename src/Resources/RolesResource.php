<?php

declare(strict_types=1);

namespace App\Resources;

use App\Database\Connection;
use Mcp\Capability\Attribute\McpResource;

/**
 * MCP resource exposing available roles and their user counts.
 */
class RolesResource
{
    /**
     * All roles with the number of users assigned to each.
     */
    #[McpResource(
        uri: 'roles://list',
        name: 'roles_list',
        mimeType: 'application/json'
    )]
    public function listRoles(): array
    {
        $pdo  = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT r.id, r.name, r.guard_name,
                    COUNT(mhr.model_id) AS user_count
             FROM roles r
             LEFT JOIN model_has_roles mhr ON mhr.role_id = r.id AND mhr.model_type = :model_type
             GROUP BY r.id, r.name, r.guard_name
             ORDER BY r.name'
        );
        $stmt->execute([':model_type' => 'App\\Models\\User']);

        return array_map(function (array $row): array {
            $row['user_count'] = (int) $row['user_count'];
            return $row;
        }, $stmt->fetchAll());
    }
}
