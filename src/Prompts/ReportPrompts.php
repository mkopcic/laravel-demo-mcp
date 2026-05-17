<?php

declare(strict_types=1);

namespace App\Prompts;

use App\Database\Connection;
use Mcp\Capability\Attribute\McpPrompt;
use Mcp\Capability\Attribute\CompletionProvider;

/**
 * MCP prompts for generating user and audit reports.
 */
class ReportPrompts
{
    /**
     * Generates a structured prompt for creating a user activity report.
     *
     * @param string $format  Output format for the report
     * @param int    $days    Number of past days to include in the report
     * @param string $groupBy How to group the data in the report
     * @return array MCP prompt messages array
     */
    #[McpPrompt(name: 'user_report')]
    public function userReport(
        #[CompletionProvider(values: ['markdown', 'json', 'csv', 'html'])]
        string $format = 'markdown',
        #[CompletionProvider(values: ['7', '14', '30', '90'])]
        int $days = 30,
        #[CompletionProvider(values: ['role', 'activity', 'registration_date'])]
        string $groupBy = 'role'
    ): array {
        $stats = $this->buildStatsContext($days);

        return [
            [
                'role'    => 'assistant',
                'content' => 'Ti si analitičar podataka koji generira izvještaje o korisnicima Laravel aplikacije. Uvijek odgovaraj na hrvatskom jeziku.',
            ],
            [
                'role'    => 'user',
                'content' => <<<EOT
Generiraj korisnički izvještaj za zadnjih {$days} dana u formatu {$format}.

Grupiraj podatke po: {$groupBy}

Kontekst iz baze podataka:
{$stats}

Izvještaj treba sadržavati:
1. Sažetak ukupnog broja korisnika po ulogama
2. Statistiku aktivnosti (ukupno, zadnjih 24h, zadnjih 7 dana)
3. Popis najaktivnijih korisnika (top 5)
4. Trend registracija
5. Preporuke na temelju podataka

Format izlaza: {$format}
EOT,
            ],
        ];
    }

    /**
     * Generates a structured prompt for creating an audit log analysis.
     *
     * @param string $severity Filter entries by severity level
     * @param int    $limit    Maximum number of log entries to analyse
     * @return array MCP prompt messages array
     */
    #[McpPrompt(name: 'audit_log')]
    public function auditLog(
        #[CompletionProvider(values: ['all', 'critical', 'warning', 'info'])]
        string $severity = 'all',
        int $limit = 100
    ): array {
        $recentLogs = $this->buildRecentLogsContext($limit);

        return [
            [
                'role'    => 'assistant',
                'content' => 'Ti si sigurnosni analitičar koji pregledava audit logove. Odgovaraj na hrvatskom. Budi koncizan i ističi anomalije.',
            ],
            [
                'role'    => 'user',
                'content' => <<<EOT
Analiziraj audit log aktivnosti (razina: {$severity}, zadnjih {$limit} zapisa).

Podatci iz activity_log tablice:
{$recentLogs}

Analiza treba uključivati:
1. Pregled vrsta aktivnosti i njihove učestalosti
2. Sumnjive uzorke (npr. višestruke promjene uloga, brisanja)
3. Najaktivniji korisnici i njihove akcije
4. Vremenski raspored aktivnosti
5. Preporuke za sigurnost ili reviziju

Posebno obrati pažnju na: promjene uloga, ažuriranja korisnika, brisanja.
EOT,
            ],
        ];
    }

    // ── Private helpers ────────────────────────────────────────────────────

    private function buildStatsContext(int $days): string
    {
        try {
            $pdo = Connection::get();

            $totalUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

            $roleStmt = $pdo->prepare(
                'SELECT r.name, COUNT(mhr.model_id) AS cnt
                 FROM roles r
                 LEFT JOIN model_has_roles mhr ON mhr.role_id = r.id AND mhr.model_type = :t
                 GROUP BY r.name ORDER BY r.name'
            );
            $roleStmt->execute([':t' => 'App\\Models\\User']);
            $roles = $roleStmt->fetchAll();

            $actStmt = $pdo->prepare(
                "SELECT COUNT(*) FILTER (WHERE created_at >= NOW() - INTERVAL '{$days} days') AS period,
                        COUNT(*) FILTER (WHERE created_at >= NOW() - INTERVAL '24 hours') AS last_24h,
                        COUNT(*) FILTER (WHERE created_at >= NOW() - INTERVAL '7 days') AS last_7d,
                        COUNT(*) AS total
                 FROM activity_log"
            );
            $actStmt->execute();
            $acts = $actStmt->fetch();

            $rolesStr = implode(', ', array_map(
                fn($r) => "{$r['name']}: {$r['cnt']}",
                $roles
            ));

            return "Ukupno korisnika: {$totalUsers}\nPo ulogama: {$rolesStr}\n"
                 . "Aktivnosti (zadnjih {$days}d): {$acts['period']}, zadnjih 24h: {$acts['last_24h']}, "
                 . "zadnjih 7d: {$acts['last_7d']}, ukupno: {$acts['total']}";
        } catch (\Throwable) {
            return "(Podaci iz baze nisu dostupni)";
        }
    }

    private function buildRecentLogsContext(int $limit): string
    {
        try {
            $pdo  = Connection::get();
            $stmt = $pdo->prepare(
                'SELECT al.description, al.created_at, u.name AS user
                 FROM activity_log al
                 LEFT JOIN users u ON u.id = al.causer_id AND al.causer_type = :t
                 ORDER BY al.created_at DESC LIMIT :limit'
            );
            $stmt->execute([':t' => 'App\\Models\\User', ':limit' => $limit]);
            $logs = $stmt->fetchAll();

            if (empty($logs)) {
                return "(Nema dostupnih log zapisa)";
            }

            return implode("\n", array_map(
                fn($l) => "[{$l['created_at']}] {$l['user']}: {$l['description']}",
                $logs
            ));
        } catch (\Throwable) {
            return "(Logovi nisu dostupni)";
        }
    }
}
