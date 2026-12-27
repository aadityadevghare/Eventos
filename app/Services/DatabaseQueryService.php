<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Validates, rewrites (with mandatory row-level security derived tables),
 * and executes strictly read-only SELECT queries generated from NL-to-SQL.
 */
class DatabaseQueryService
{
    private BaseConnection $db;
    private ChatPermissionService $permissions;

    /** @var list<string> */
    private array $forbiddenKeywords = [
        'INSERT', 'UPDATE', 'DELETE', 'DROP', 'ALTER', 'TRUNCATE', 'CREATE',
        'REPLACE', 'GRANT', 'REVOKE', 'RENAME', 'CALL', 'EXEC', 'EXECUTE',
        'PREPARE', 'DEALLOCATE', 'SET', 'SHOW', 'DESCRIBE', 'EXPLAIN', 'USE',
        'LOCK', 'UNLOCK', 'LOAD_FILE', 'OUTFILE', 'DUMPFILE', 'BENCHMARK',
        'SLEEP', 'HANDLER', 'DO', 'INTO',
    ];

    /** @var list<string> */
    private array $forbiddenPrefixes = [
        'information_schema', 'performance_schema', 'mysql', 'sys',
    ];

    public function __construct(?BaseConnection $db = null, ?ChatPermissionService $permissions = null)
    {
        $this->db          = $db ?? Database::connect();
        $this->permissions = $permissions ?? new ChatPermissionService();
    }

    /**
     * Validate, apply role-based row-level table scoping, and execute a read-only SQL query.
     *
     * @return array{ok: bool, rows?: list<array<string, mixed>>, row_count?: int, error?: string, unauthorized?: bool}
     */
    public function executeAuthorizedSelect(string $rawSql, array $actor): array
    {
        $sql = trim($rawSql);
        $sql = rtrim($sql, "; \t\n\r\0\x0B");

        if ($sql === '') {
            return ['ok' => false, 'error' => 'Empty database query.'];
        }

        // Block comments and stacked statements before literal masking
        if (str_contains($sql, '--') || str_contains($sql, '/*') || str_contains($sql, '*/') || str_contains($sql, '#')) {
            return ['ok' => false, 'unauthorized' => true, 'error' => 'SQL comments are not permitted in chatbot queries.'];
        }

        [$masked, $literals] = $this->extractStringLiterals($sql);

        if (str_contains($masked, ';')) {
            return ['ok' => false, 'unauthorized' => true, 'error' => 'Multiple SQL statements are not permitted.'];
        }

        if (! preg_match('/^\s*(SELECT|WITH)\b/i', $masked)) {
            return ['ok' => false, 'unauthorized' => true, 'error' => 'Only read-only SELECT queries are permitted.'];
        }

        // Check forbidden DDL/DML/system keywords
        foreach ($this->forbiddenKeywords as $kw) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $masked)) {
                return ['ok' => false, 'unauthorized' => true, 'error' => "Operation '{$kw}' is blocked for security."];
            }
        }

        foreach ($this->forbiddenPrefixes as $schemaName) {
            if (preg_match('/\b' . preg_quote($schemaName, '/') . '\s*\./i', $masked)) {
                return ['ok' => false, 'unauthorized' => true, 'error' => "Access to system schema '{$schemaName}' is forbidden."];
            }
        }

        // Block explicit references to sensitive columns
        foreach ($this->permissions->getBlockedColumns() as $col) {
            if (preg_match('/\b' . preg_quote($col, '/') . '\b/i', $masked)) {
                return ['ok' => false, 'unauthorized' => true, 'error' => "Access to sensitive column '{$col}' is strictly restricted."];
            }
        }

        // Block positional placeholders coming from LLM so our own bindings stay aligned
        if (str_contains($masked, '?')) {
            return ['ok' => false, 'error' => 'Unbound placeholders are not permitted in generated SQL.'];
        }

        // Collect CTE names declared with WITH ... AS (...)
        $cteNames = [];
        if (preg_match('/^\s*WITH\b/i', $masked)) {
            if (preg_match_all('/(?:WITH|,)\s*`?([a-zA-Z_][a-zA-Z0-9_]*)`?\s+AS\s*\(/i', $masked, $cteMatches)) {
                foreach ($cteMatches[1] as $cte) {
                    $cteNames[] = strtolower($cte);
                }
            }
        }

        $policies = $this->permissions->getScopedTablePolicies($actor);

        // Enforce comma-join ban? Rewrite FROM/JOIN table references left-to-right.
        $rewriteResult = $this->rewriteScopedTables($masked, $policies, $cteNames, (string) ($actor['role'] ?? 'guest'));
        if (! $rewriteResult['ok']) {
            return $rewriteResult;
        }

        $rewrittenMasked = $rewriteResult['sql'];
        $bindings        = $rewriteResult['bindings'];

        // Cap outer LIMIT to protect memory & response size
        $rewrittenMasked = $this->enforceLimit($rewrittenMasked, 50, 100);

        // Restore string literals safely
        $finalSql = $this->restoreStringLiterals($rewrittenMasked, $literals);

        try {
            $query = $this->db->query($finalSql, $bindings);
            $rows  = $query->getResultArray();
            $rows  = $this->sanitizeRows($rows);

            return [
                'ok'        => true,
                'rows'      => $rows,
                'row_count' => count($rows),
            ];
        } catch (\Throwable $e) {
            log_message('error', 'Chatbot SQL execution error: ' . $e->getMessage());
            return [
                'ok'    => false,
                'error' => 'Database query failed: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Tokenize single/double-quoted string literals so table/keyword parsing
     * never misinterprets text inside quotes.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function extractStringLiterals(string $sql): array
    {
        $literals = [];
        $out      = '';
        $len      = strlen($sql);
        $i        = 0;

        while ($i < $len) {
            $ch = $sql[$i];
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                $j     = $i + 1;
                while ($j < $len) {
                    if ($sql[$j] === '\\' && $j + 1 < $len) {
                        $j += 2;
                        continue;
                    }
                    if ($sql[$j] === $quote) {
                        if ($j + 1 < $len && $sql[$j + 1] === $quote) {
                            $j += 2;
                            continue;
                        }
                        $j++;
                        break;
                    }
                    $j++;
                }
                $idx        = count($literals);
                $literals[] = substr($sql, $i, $j - $i);
                $out       .= "__STR_LIT_{$idx}__";
                $i          = $j;
                continue;
            }
            $out .= $ch;
            $i++;
        }

        return [$out, $literals];
    }

    private function restoreStringLiterals(string $masked, array $literals): string
    {
        return preg_replace_callback('/__STR_LIT_(\d+)__/', static function ($m) use ($literals) {
            $idx = (int) $m[1];
            return $literals[$idx] ?? "''";
        }, $masked) ?? $masked;
    }

    /**
     * Validates every FROM/JOIN table against the actor's allowlist and wraps
     * it in its parameterized row-level security subquery.
     */
    private function rewriteScopedTables(string $maskedSql, array $policies, array $cteNames, string $actorRole = 'guest'): array
    {
        $bindings            = [];
        $error               = null;
        $missingIsSchemaMiss = false;

        // Detect comma-separated tables in FROM clause (e.g. FROM users, roles) which could bypass JOIN scanning
        $keywordsStop = 'WHERE|GROUP|ORDER|HAVING|LIMIT|UNION|EXCEPT|INTERSECT|ON|USING|INNER|LEFT|RIGHT|CROSS|FULL|OUTER|NATURAL|JOIN|SET|VALUES';

        $pattern = '/\b(FROM|JOIN)\s+(?!\()(`?[a-zA-Z_][a-zA-Z0-9_]*`?)(?:\s+(?:AS\s+)?(?!(?:' . $keywordsStop . ')\b)([a-zA-Z_][a-zA-Z0-9_]*))?/i';

        $rewritten = preg_replace_callback($pattern, function ($m) use ($policies, $cteNames, $actorRole, &$bindings, &$error, &$missingIsSchemaMiss) {
            if ($error !== null) {
                return $m[0];
            }

            $clause    = strtoupper($m[1]);
            $tableRaw  = trim($m[2], '`');
            $tableName = strtolower($tableRaw);
            $alias     = isset($m[3]) && $m[3] !== '' ? $m[3] : null;

            if (in_array($tableName, $cteNames, true)) {
                return $m[0];
            }

            if (! isset($policies[$tableName])) {
                if ($actorRole === 'super_admin') {
                    $missingIsSchemaMiss = true;
                    $error               = "Table '{$tableRaw}' does not exist in the schema. Valid tables include: " . implode(', ', array_keys($policies));
                } else {
                    $error = "Table '{$tableRaw}' is not accessible for your role.";
                }
                return $m[0];
            }

            $policy = $policies[$tableName];
            $subSql = $policy['sql'];
            foreach ($policy['bindings'] as $b) {
                $bindings[] = $b;
            }

            $effectiveAlias = $alias ?: $tableRaw;

            return $clause . ' (' . $subSql . ') AS `' . $effectiveAlias . '`';
        }, $maskedSql);

        if ($error !== null) {
            return ['ok' => false, 'unauthorized' => ! $missingIsSchemaMiss, 'error' => $error];
        }

        // Also disallow comma-joins after a rewritten FROM/JOIN derived table like `FROM (...) AS `e`, users u`
        // without falsely flagging `SELECT COALESCE(...) AS col_alias, next_col`!
        $fromPos = stripos((string) $rewritten, 'FROM');
        if ($fromPos !== false) {
            $fromTail = substr((string) $rewritten, $fromPos);
            $clauseEnd = preg_match('/\b(WHERE|GROUP\s+BY|HAVING|ORDER\s+BY|LIMIT|UNION)\b/i', $fromTail, $cm, PREG_OFFSET_CAPTURE)
                ? substr($fromTail, 0, $cm[0][1])
                : $fromTail;
            if (preg_match('/\)\s+AS\s+`?[a-zA-Z_][a-zA-Z0-9_]*`?\s*,\s*`?[a-zA-Z_]/i', $clauseEnd)) {
                return ['ok' => false, 'unauthorized' => true, 'error' => 'Please use explicit JOIN syntax instead of comma-separated tables.'];
            }
        }

        return [
            'ok'       => true,
            'sql'      => (string) $rewritten,
            'bindings' => $bindings,
        ];
    }

    private function enforceLimit(string $sql, int $defaultLimit, int $maxLimit): string
    {
        if (preg_match('/\bLIMIT\s+(\d+)(?:\s*,\s*(\d+))?\s*$/i', $sql, $m)) {
            $limitVal = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : (int) $m[1];
            if ($limitVal > $maxLimit) {
                return preg_replace('/\bLIMIT\s+\d+(?:\s*,\s*\d+)?\s*$/i', 'LIMIT ' . $maxLimit, $sql) ?? $sql;
            }
            return $sql;
        }

        return $sql . ' LIMIT ' . $defaultLimit;
    }

    private function sanitizeRows(array $rows): array
    {
        $blocked = array_flip($this->permissions->getBlockedColumns());
        $clean   = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $item = [];
            foreach ($row as $k => $v) {
                if (isset($blocked[strtolower((string) $k)])) {
                    continue;
                }
                if (is_string($v) && strlen($v) > 600) {
                    $v = mb_strimwidth($v, 0, 600, '...');
                }
                $item[$k] = $v;
            }
            $clean[] = $item;
        }

        return $clean;
    }
}
