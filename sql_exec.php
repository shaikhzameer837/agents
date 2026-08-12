<?php
// sql_exec.php — helpers for the Master AI to run SQL safely (admin-confirmed).

/** Human-readable schema of every table, for the Master AI to write correct SQL. */
function db_schema_text(mysqli $mysqli): string {
    $out = [];
    $tr = $mysqli->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name');
    while ($t = $tr->fetch_assoc()) {
        $tbl = $t['table_name'];
        $cols = [];
        $cr = $mysqli->query("SHOW COLUMNS FROM `$tbl`");
        while ($c = $cr->fetch_assoc()) {
            $cols[] = $c['Field'] . ' ' . $c['Type'] . ($c['Key'] === 'PRI' ? ' PK' : '');
        }
        $out[] = "`$tbl`(" . implode(', ', $cols) . ")";
    }
    return implode("\n", $out);
}

/** True if the statement is a read-only query. */
function is_read_query(string $q): bool {
    return (bool) preg_match('/^\s*(select|show|describe|desc|explain)\b/i', $q);
}

/** Strip a single trailing ";" and reject multi-statement input. */
function single_statement(string $q): ?string {
    $q = trim($q);
    $q = rtrim($q, ';');
    // Reject an embedded ";" (naive multi-statement guard).
    if (strpos($q, ';') !== false) { return null; }
    return $q === '' ? null : $q;
}

/** Run a SELECT/SHOW and return formatted rows as text. */
function run_sql_read(mysqli $mysqli, string $query): array {
    $q = single_statement($query);
    if ($q === null) { return ['ok' => false, 'text' => 'Only a single statement is allowed.']; }
    if (!is_read_query($q)) { return ['ok' => false, 'text' => 'That is not a read-only query.']; }

    $res = $mysqli->query($q);
    if ($res === false) { return ['ok' => false, 'text' => 'SQL error: ' . $mysqli->error]; }

    $rows = [];
    while ($row = $res->fetch_assoc()) { $rows[] = $row; if (count($rows) >= 50) break; }
    if (empty($rows)) { return ['ok' => true, 'text' => '(0 rows)']; }

    // Simple aligned-ish text table.
    $cols = array_keys($rows[0]);
    $lines = [implode(' | ', $cols)];
    foreach ($rows as $r) {
        $vals = array_map(function ($v) { return $v === null ? 'NULL' : (string) $v; }, array_values($r));
        $lines[] = implode(' | ', $vals);
    }
    return ['ok' => true, 'text' => implode("\n", $lines) . "\n(" . count($rows) . " row(s))"];
}

/** Run a single write statement (INSERT/UPDATE/DELETE/DDL) and describe the outcome. */
function run_sql_write(mysqli $mysqli, string $query): array {
    $q = single_statement($query);
    if ($q === null) { return ['ok' => false, 'text' => 'Only a single statement is allowed.']; }
    if (is_read_query($q)) {
        // A read slipped into the write path — just run and format it.
        return run_sql_read($mysqli, $q);
    }

    $res = $mysqli->query($q);
    if ($res === false) { return ['ok' => false, 'text' => 'SQL error: ' . $mysqli->error]; }

    $affected = $mysqli->affected_rows;
    $insertId = $mysqli->insert_id;
    $msg = "Done. Rows affected: {$affected}.";
    if ($insertId > 0) { $msg .= " New id: {$insertId}."; }
    return ['ok' => true, 'text' => $msg];
}
