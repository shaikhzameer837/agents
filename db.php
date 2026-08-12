<?php
// db.php — shared MySQL (MariaDB) connection for the "agent" database.
$DB_HOST = '127.0.0.1';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'agent';

$mysqli = @new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($mysqli->connect_errno) {
    http_response_code(500);
    die('Database connection failed: ' . htmlspecialchars($mysqli->connect_error));
}
$mysqli->set_charset('utf8mb4');

/**
 * Which agent ids may the current user access?
 *   null  => all agents (admins).
 *   array => only these agent ids (normal users; may be empty = none).
 */
function accessible_agent_ids(mysqli $mysqli): ?array {
    if ((int) ($_SESSION['role'] ?? 0) === 1) { return null; }   // admin sees all
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $ids = [];
    $stmt = $mysqli->prepare('SELECT agent_id FROM user_agents WHERE user_id = ?');
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $ids[] = (int) $row['agent_id']; }
    $stmt->close();
    return $ids;
}

/** Can the current user access this specific agent id? */
function can_access_agent(mysqli $mysqli, int $agentId): bool {
    $allowed = accessible_agent_ids($mysqli);
    return $allowed === null || in_array($agentId, $allowed, true);
}

/** Build a safe "AND a.id IN (...)" clause for the current user, or '' for admins. */
function agent_access_sql(mysqli $mysqli, string $col = 'a.id'): string {
    $allowed = accessible_agent_ids($mysqli);
    if ($allowed === null) { return ''; }
    if (empty($allowed)) { return " AND 1=0 "; }           // no agents assigned
    $ints = array_map('intval', $allowed);
    return " AND $col IN (" . implode(',', $ints) . ") ";
}
