<?php

declare(strict_types=1);

namespace Tests;

use App\Tools\ActivityTools;
use App\Tools\UserTools;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests for UserTools and ActivityTools.
 *
 * Requires a live PostgreSQL connection (uses phpunit.xml.dist env vars).
 * Run: vendor/bin/phpunit
 */
class ToolsTest extends TestCase
{
    private UserTools $userTools;
    private ActivityTools $activityTools;

    protected function setUp(): void
    {
        $this->userTools     = new UserTools();
        $this->activityTools = new ActivityTools();
    }

    // ── UserTools ───────────────────────────────────────────────────────────

    public function testGetUsersReturnsArray(): void
    {
        $result = $this->userTools->getUsers();

        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertArrayHasKey('page', $result);
        $this->assertArrayHasKey('per_page', $result);
        $this->assertArrayHasKey('last_page', $result);
        $this->assertIsArray($result['data']);
        $this->assertIsInt($result['total']);
    }

    public function testGetUsersPagination(): void
    {
        $result = $this->userTools->getUsers(page: 1, limit: 5);

        $this->assertSame(1, $result['page']);
        $this->assertSame(5, $result['per_page']);
        $this->assertLessThanOrEqual(5, count($result['data']));
    }

    public function testGetUsersDataStructure(): void
    {
        $result = $this->userTools->getUsers(limit: 1);

        if (!empty($result['data'])) {
            $user = $result['data'][0];
            $this->assertArrayHasKey('id', $user);
            $this->assertArrayHasKey('name', $user);
            $this->assertArrayHasKey('email', $user);
            $this->assertArrayHasKey('roles', $user);
            $this->assertIsArray($user['roles']);
        } else {
            $this->markTestSkipped('Nema korisnika u bazi.');
        }
    }

    public function testGetNonExistentUserThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/nije pronađen/');

        $this->userTools->getUser(999999);
    }

    public function testCreateUpdateDeleteUser(): void
    {
        $email = 'phpunit-test-' . time() . '@example.com';

        // Create
        $created = $this->userTools->createUser(
            name: 'PHPUnit Test',
            email: $email,
            password: 'SecurePass123!',
            role: 'user'
        );

        $this->assertArrayHasKey('id', $created);
        $this->assertSame($email, $created['email']);
        $this->assertContains('user', $created['roles']);

        $userId = (int) $created['id'];

        // Update
        $updated = $this->userTools->updateUser($userId, name: 'PHPUnit Updated');
        $this->assertSame('PHPUnit Updated', $updated['name']);

        // Delete
        $deleted = $this->userTools->deleteUser($userId);
        $this->assertTrue($deleted['deleted']);
        $this->assertSame($userId, $deleted['user_id']);
    }

    public function testCreateUserDuplicateEmailThrows(): void
    {
        $email = 'test-dup-' . time() . '@example.com';

        $created = $this->userTools->createUser(
            name: 'Dup Test',
            email: $email,
            password: 'password123',
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/već zauzet/');

        try {
            $this->userTools->createUser(
                name: 'Dup Test 2',
                email: $email,
                password: 'password123',
            );
        } finally {
            $this->userTools->deleteUser((int) $created['id']);
        }
    }

    public function testAssignInvalidRoleThrows(): void
    {
        $result = $this->userTools->getUsers(limit: 1);

        if (empty($result['data'])) {
            $this->markTestSkipped('Nema korisnika za testiranje.');
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/nije pronađena/');

        $this->userTools->assignRole((int) $result['data'][0]['id'], 'nepostojeca_uloga');
    }

    // ── ActivityTools ───────────────────────────────────────────────────────

    public function testGetActivitiesReturnsArray(): void
    {
        $result = $this->activityTools->getActivities(limit: 10);

        $this->assertIsArray($result);
        $this->assertLessThanOrEqual(10, count($result));
    }

    public function testGetStatsStructure(): void
    {
        $stats = $this->activityTools->getStats();

        $this->assertArrayHasKey('user_stats', $stats);
        $this->assertArrayHasKey('activity_stats', $stats);
        $this->assertArrayHasKey('top_active_users', $stats);
        $this->assertArrayHasKey('total', $stats['user_stats']);
        $this->assertArrayHasKey('by_role', $stats['user_stats']);
        $this->assertArrayHasKey('total_activities', $stats['activity_stats']);
        $this->assertArrayHasKey('last_24h', $stats['activity_stats']);
        $this->assertArrayHasKey('last_7d', $stats['activity_stats']);
        $this->assertIsInt($stats['user_stats']['total']);
    }
}
