<?php

declare(strict_types=1);

namespace App\Resources;

use App\Database\Connection;
use Mcp\Capability\Attribute\McpResource;

/**
 * MCP resource exposing application configuration and database metadata.
 */
class ConfigResource
{
    /**
     * Application configuration and live database statistics.
     */
    #[McpResource(
        uri: 'config://app',
        name: 'app_config',
        mimeType: 'application/json'
    )]
    public function appConfig(): array
    {
        $pdo = Connection::get();

        $userCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $roleCount = (int) $pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn();
        $actCount  = (int) $pdo->query('SELECT COUNT(*) FROM activity_log')->fetchColumn();

        return [
            'app' => [
                'name'        => 'laravel-postgresql-demo',
                'description' => 'Laravel 12 + PostgreSQL + Spatie Permission + Tabler UI demo',
                'php_version' => PHP_VERSION,
            ],
            'database' => [
                'driver'   => 'pgsql',
                'host'     => getenv('DB_HOST') ?: '127.0.0.1',
                'port'     => getenv('DB_PORT') ?: '15432',
                'database' => getenv('DB_DATABASE') ?: 'postgresql_test',
            ],
            'stats' => [
                'total_users'      => $userCount,
                'total_roles'      => $roleCount,
                'total_activities' => $actCount,
            ],
            'mcp_server' => [
                'name'      => 'laravel-demo-mcp',
                'version'   => '1.0.0',
                'transport' => 'stdio',
                'tools'     => ['get_users', 'get_user', 'create_user', 'update_user', 'assign_role', 'delete_user', 'get_activities', 'get_stats'],
                'resources' => ['users://list', 'users://{id}', 'roles://list', 'activity://recent', 'config://app'],
                'prompts'   => ['user_report', 'audit_log'],
            ],
        ];
    }
}
