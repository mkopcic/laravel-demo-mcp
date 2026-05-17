<?php

declare(strict_types=1);

namespace App\Resources;

use App\Database\Connection;
use Mcp\Capability\Attribute\McpResource;
use Mcp\Capability\Attribute\McpResourceTemplate;

/**
 * MCP resources exposing user data from the Laravel PostgreSQL demo.
 */
class UsersResource
{
    /**
     * Full list of all users with their roles.
     */
    #[McpResource(
        uri: 'users://list',
        name: 'users_list',
        mimeType: 'application/json'
    )]
    public function listUsers(): array
    {
        $pdo  = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.name, u.email, u.created_at,
                    COALESCE(
                        array_agg(r.name ORDER BY r.name) FILTER (WHERE r.name IS NOT NULL),
                        ARRAY[]::text[]
                    ) AS roles
             FROM users u
             LEFT JOIN model_has_roles mhr ON mhr.model_id = u.id AND mhr.model_type = :model_type
             LEFT JOIN roles r ON r.id = mhr.role_id
             GROUP BY u.id, u.name, u.email, u.created_at
             ORDER BY u.created_at DESC'
        );
        $stmt->execute([':model_type' => 'App\\Models\\User']);

        return array_map(function (array $row): array {
            $row['roles'] = $this->parsePostgresArray($row['roles']);
            return $row;
        }, $stmt->fetchAll());
    }

    /**
     * Single user by ID with roles and activity count.
     *
     * @param string $id User ID
     */
    #[McpResourceTemplate(
        uriTemplate: 'users://{id}',
        name: 'user_detail',
        mimeType: 'application/json'
    )]
    public function getUser(string $id): array
    {
        $pdo  = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT u.id, u.name, u.email, u.created_at,
                    COALESCE(
                        array_agg(r.name ORDER BY r.name) FILTER (WHERE r.name IS NOT NULL),
                        ARRAY[]::text[]
                    ) AS roles
             FROM users u
             LEFT JOIN model_has_roles mhr ON mhr.model_id = u.id AND mhr.model_type = :model_type
             LEFT JOIN roles r ON r.id = mhr.role_id
             WHERE u.id = :id
             GROUP BY u.id, u.name, u.email, u.created_at'
        );
        $stmt->execute([':model_type' => 'App\\Models\\User', ':id' => (int) $id]);
        $user = $stmt->fetch();

        if (!$user) {
            throw new \RuntimeException("Korisnik s ID={$id} nije pronađen.");
        }

        $user['roles'] = $this->parsePostgresArray($user['roles']);

        $actStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM activity_log WHERE causer_type = :type AND causer_id = :id'
        );
        $actStmt->execute([':type' => 'App\\Models\\User', ':id' => (int) $id]);
        $user['activity_count'] = (int) $actStmt->fetchColumn();

        return $user;
    }

    private function parsePostgresArray(string $value): array
    {
        $value = trim($value, '{}');
        if ($value === '') {
            return [];
        }
        return array_map('trim', explode(',', $value));
    }
}
