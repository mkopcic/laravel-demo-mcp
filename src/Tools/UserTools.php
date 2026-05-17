<?php

declare(strict_types=1);

namespace App\Tools;

use App\Database\Connection;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;

/**
 * MCP tools for managing users in the Laravel PostgreSQL demo application.
 * Uses Spatie Permission tables: users, roles, model_has_roles.
 */
class UserTools
{
    /**
     * Returns a paginated list of users with their assigned roles.
     *
     * @param int $page  Page number (starting from 1)
     * @param int $limit Results per page (max 100)
     * @return array Paginated users with roles, total count and pagination info
     */
    #[McpTool(name: 'get_users')]
    public function getUsers(
        #[Schema(minimum: 1)]
        int $page = 1,
        #[Schema(minimum: 1, maximum: 100)]
        int $limit = 20
    ): array {
        $pdo    = Connection::get();
        $offset = ($page - 1) * $limit;

        $countStmt = $pdo->query('SELECT COUNT(*) FROM users');
        $total     = (int) $countStmt->fetchColumn();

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
             ORDER BY u.created_at DESC
             LIMIT :limit OFFSET :offset'
        );

        $stmt->execute([
            ':model_type' => 'App\\Models\\User',
            ':limit'      => $limit,
            ':offset'     => $offset,
        ]);

        $users = array_map(function (array $row): array {
            $row['roles'] = $this->parsePostgresArray($row['roles']);
            return $row;
        }, $stmt->fetchAll());

        return [
            'data'       => $users,
            'total'      => $total,
            'page'       => $page,
            'per_page'   => $limit,
            'last_page'  => (int) ceil($total / $limit),
        ];
    }

    /**
     * Returns a single user by ID with their roles and recent activity count.
     *
     * @param int $id User ID
     * @return array User data with roles and activity_count
     * @throws \InvalidArgumentException If user is not found
     */
    #[McpTool(name: 'get_user')]
    public function getUser(
        #[Schema(minimum: 1)]
        int $id
    ): array {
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
        $stmt->execute([':model_type' => 'App\\Models\\User', ':id' => $id]);
        $user = $stmt->fetch();

        if (!$user) {
            throw new \InvalidArgumentException("Korisnik s ID={$id} nije pronađen.");
        }

        $user['roles'] = $this->parsePostgresArray($user['roles']);

        $actStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM activity_log WHERE causer_type = :causer_type AND causer_id = :id'
        );
        $actStmt->execute([':causer_type' => 'App\\Models\\User', ':id' => $id]);
        $user['activity_count'] = (int) $actStmt->fetchColumn();

        return $user;
    }

    /**
     * Creates a new user account with optional role assignment.
     *
     * @param string      $name     Full name
     * @param string      $email    Unique email address
     * @param string      $password Plain-text password (will be bcrypt-hashed)
     * @param string|null $role     Role name to assign (e.g. "user", "admin")
     * @return array Created user data
     * @throws \InvalidArgumentException If email already exists or role not found
     */
    #[McpTool(name: 'create_user')]
    public function createUser(
        #[Schema(minLength: 2, maxLength: 255)]
        string $name,
        #[Schema(format: 'email')]
        string $email,
        #[Schema(minLength: 8)]
        string $password,
        ?string $role = 'user'
    ): array {
        $pdo = Connection::get();

        $check = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $check->execute([':email' => $email]);
        if ($check->fetch()) {
            throw new \InvalidArgumentException("Email '{$email}' je već zauzet.");
        }

        $hashed = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password, created_at, updated_at)
             VALUES (:name, :email, :password, NOW(), NOW())
             RETURNING id, name, email, created_at'
        );
        $stmt->execute([':name' => $name, ':email' => $email, ':password' => $hashed]);
        $user = $stmt->fetch();

        if ($role !== null) {
            $this->assignRoleToUser((int) $user['id'], $role);
            $user['roles'] = [$role];
        } else {
            $user['roles'] = [];
        }

        return $user;
    }

    /**
     * Updates an existing user's name and/or email address.
     *
     * @param int         $id    User ID
     * @param string|null $name  New name (optional)
     * @param string|null $email New email (optional)
     * @return array Updated user data
     * @throws \InvalidArgumentException If user not found or email already taken
     */
    #[McpTool(name: 'update_user')]
    public function updateUser(
        #[Schema(minimum: 1)]
        int $id,
        #[Schema(minLength: 2, maxLength: 255)]
        ?string $name = null,
        #[Schema(format: 'email')]
        ?string $email = null
    ): array {
        $pdo = Connection::get();

        $existing = $pdo->prepare('SELECT id, name, email FROM users WHERE id = :id');
        $existing->execute([':id' => $id]);
        $user = $existing->fetch();

        if (!$user) {
            throw new \InvalidArgumentException("Korisnik s ID={$id} nije pronađen.");
        }

        if ($email !== null && $email !== $user['email']) {
            $emailCheck = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id != :id');
            $emailCheck->execute([':email' => $email, ':id' => $id]);
            if ($emailCheck->fetch()) {
                throw new \InvalidArgumentException("Email '{$email}' je već zauzet.");
            }
        }

        $newName  = $name  ?? $user['name'];
        $newEmail = $email ?? $user['email'];

        $stmt = $pdo->prepare(
            'UPDATE users SET name = :name, email = :email, updated_at = NOW()
             WHERE id = :id
             RETURNING id, name, email, created_at'
        );
        $stmt->execute([':name' => $newName, ':email' => $newEmail, ':id' => $id]);

        return $stmt->fetch();
    }

    /**
     * Assigns a role to a user, replacing any existing roles.
     *
     * @param int    $userId   User ID
     * @param string $roleName Role name (e.g. "admin", "user")
     * @return array Result with user_id, role, and status message
     * @throws \InvalidArgumentException If user or role not found
     */
    #[McpTool(name: 'assign_role')]
    public function assignRole(
        #[Schema(minimum: 1)]
        int $userId,
        #[Schema(pattern: '^[a-z_]+$')]
        string $roleName
    ): array {
        $this->assignRoleToUser($userId, $roleName);

        return [
            'user_id' => $userId,
            'role'    => $roleName,
            'status'  => "Uloga '{$roleName}' uspješno dodijeljena korisniku ID={$userId}.",
        ];
    }

    /**
     * Deletes a user by ID.
     *
     * @param int $id User ID
     * @return array Confirmation message
     * @throws \InvalidArgumentException If user not found
     */
    #[McpTool(name: 'delete_user')]
    public function deleteUser(
        #[Schema(minimum: 1)]
        int $id
    ): array {
        $pdo = Connection::get();

        $check = $pdo->prepare('SELECT id, name FROM users WHERE id = :id');
        $check->execute([':id' => $id]);
        $user = $check->fetch();

        if (!$user) {
            throw new \InvalidArgumentException("Korisnik s ID={$id} nije pronađen.");
        }

        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $id]);

        return [
            'deleted' => true,
            'user_id' => $id,
            'message' => "Korisnik '{$user['name']}' (ID={$id}) je obrisan.",
        ];
    }

    // ── Internal helpers ────────────────────────────────────────────────────

    /**
     * Assigns a role to a user by inserting into model_has_roles.
     * Removes all existing roles first (sync behaviour).
     */
    private function assignRoleToUser(int $userId, string $roleName): void
    {
        $pdo = Connection::get();

        $userCheck = $pdo->prepare('SELECT id FROM users WHERE id = :id');
        $userCheck->execute([':id' => $userId]);
        if (!$userCheck->fetch()) {
            throw new \InvalidArgumentException("Korisnik s ID={$userId} nije pronađen.");
        }

        $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE name = :name AND guard_name = 'web'");
        $roleStmt->execute([':name' => $roleName]);
        $role = $roleStmt->fetch();

        if (!$role) {
            throw new \InvalidArgumentException("Uloga '{$roleName}' nije pronađena.");
        }

        $pdo->prepare(
            "DELETE FROM model_has_roles WHERE model_id = :id AND model_type = :type"
        )->execute([':id' => $userId, ':type' => 'App\\Models\\User']);

        $pdo->prepare(
            "INSERT INTO model_has_roles (role_id, model_type, model_id)
             VALUES (:role_id, :model_type, :model_id)
             ON CONFLICT DO NOTHING"
        )->execute([
            ':role_id'    => $role['id'],
            ':model_type' => 'App\\Models\\User',
            ':model_id'   => $userId,
        ]);
    }

    /**
     * Parses a PostgreSQL array string (e.g. "{admin,user}") into a PHP array.
     */
    private function parsePostgresArray(string $value): array
    {
        $value = trim($value, '{}');
        if ($value === '') {
            return [];
        }
        return array_map('trim', explode(',', $value));
    }
}
