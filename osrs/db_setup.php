<?php
/**
 * 1-Click Aiven Cloud MySQL Health Check & Database Importer
 */

require_once __DIR__ . '/db_connect.php';

$expectedTables = [
    'classes',
    'results',
    'result_items',
    'students',
    'subjects',
    'system_settings',
    'users',
];

$sqlFilePath = __DIR__ . '/database/osrs_db.sql';
$d1SqlFilePath = __DIR__ . '/database/osrs_d1.sql';

/**
 * Inspect current database health, SSL status, tables, and admin user.
 */
function inspectDatabaseHealth($conn, DatabaseConnection $dbManager, array $expectedTables): array
{
    $driver = $dbManager->getDriver();
    $health = [
        'status' => 'error',
        'driver' => $driver,
        'php_version' => PHP_VERSION,
        'db_connected' => false,
        'host' => $dbManager->getHost(),
        'port' => $dbManager->getPort(),
        'database' => $dbManager->getDatabase(),
        'username' => $dbManager->getUsername(),
        'ssl_enabled' => $dbManager->isSslEnabled(),
        'ssl_active' => false,
        'ssl_cipher' => null,
        'server_version' => null,
        'tables' => [],
        'table_counts' => [],
        'missing_tables' => $expectedTables,
        'admin_exists' => false,
        'admin_username' => null,
        'env_sources' => $dbManager->getEnvSources(),
        'error' => $dbManager->getLastError(),
    ];

    if (!is_db_conn($conn)) {
        return $health;
    }

    $health['db_connected'] = true;
    $health['server_version'] = $conn->server_info ?? null;

    if ($driver === 'd1') {
        $health['ssl_active'] = true;
        $health['ssl_cipher'] = 'HTTPS TLS 1.3 (Cloudflare D1 API)';
    } else {
        $sslRes = $conn->query("SHOW STATUS LIKE 'Ssl_cipher'");
        if (is_db_result($sslRes)) {
            $row = $sslRes->fetch_assoc();
            $cipher = $row['Value'] ?? '';
            $health['ssl_cipher'] = $cipher !== '' ? $cipher : null;
            $health['ssl_active'] = ($cipher !== '');
        }
    }

    $tblRes = $conn->query("SHOW TABLES");
    $existingTables = [];
    if (is_db_result($tblRes)) {
        while ($row = $tblRes->fetch_row()) {
            $tblName = $row[0];
            $existingTables[] = $tblName;
            $safeTbl = str_replace('`', '', $tblName);
            $cntRes = $conn->query("SELECT COUNT(*) AS cnt FROM `{$safeTbl}`");
            if (is_db_result($cntRes)) {
                $cntRow = $cntRes->fetch_assoc();
                $health['table_counts'][$tblName] = (int)($cntRow['cnt'] ?? 0);
            }
        }
    }

    $health['tables'] = $existingTables;
    $health['missing_tables'] = array_values(array_diff($expectedTables, $existingTables));

    if (in_array('users', $existingTables, true)) {
        $admRes = $conn->query("SELECT id, username, firstname, lastname, type FROM users WHERE username = 'admin' AND type = 1 LIMIT 1");
        if (is_db_result($admRes) && $admRes->num_rows > 0) {
            $adm = $admRes->fetch_assoc();
            $health['admin_exists'] = true;
            $health['admin_username'] = $adm['username'] ?? 'admin';
        }
    }

    if ($health['db_connected'] && empty($health['missing_tables']) && $health['admin_exists']) {
        $health['status'] = 'ok';
    } elseif ($health['db_connected']) {
        $health['status'] = 'needs_import';
    }

    return $health;
}

/**
 * Parse an SQL dump into clean individual executable SQL statements.
 */
function parseSqlStatements(string $sqlContent): array
{
    $lines = preg_split("/\r\n|\n|\r/", $sqlContent);
    $cleanLines = [];
    foreach ($lines as $line) {
        $trimmed = ltrim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
            continue;
        }
        $cleanLines[] = $line;
    }
    $sql = implode("\n", $cleanLines);

    // Strip /* ... */ comments while ignoring quoted strings
    $statements = [];
    $buffer = '';
    $len = strlen($sql);
    $inSingleQuote = false;
    $inDoubleQuote = false;
    $inBacktick = false;
    $inBlockComment = false;

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inBlockComment) {
            if ($ch === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }

        if (!$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }
        }

        if ($ch === '\\' && ($inSingleQuote || $inDoubleQuote)) {
            $buffer .= $ch . $next;
            $i++;
            continue;
        }

        if ($ch === "'" && !$inDoubleQuote && !$inBacktick) {
            if ($inSingleQuote && $next === "'") {
                $buffer .= "''";
                $i++;
                continue;
            }
            $inSingleQuote = !$inSingleQuote;
            $buffer .= $ch;
            continue;
        }

        if ($ch === '"' && !$inSingleQuote && !$inBacktick) {
            $inDoubleQuote = !$inDoubleQuote;
            $buffer .= $ch;
            continue;
        }

        if ($ch === '`' && !$inSingleQuote && !$inDoubleQuote) {
            $inBacktick = !$inBacktick;
            $buffer .= $ch;
            continue;
        }

        if ($ch === ';' && !$inSingleQuote && !$inDoubleQuote && !$inBacktick) {
            $stmt = trim($buffer);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $ch;
    }

    $tail = trim($buffer);
    if ($tail !== '') {
        $statements[] = $tail;
    }

    return $statements;
}

/**
 * Inject inline PRIMARY KEY into CREATE TABLE statements when phpMyAdmin dump
 * defines ADD PRIMARY KEY later in ALTER TABLE (required for Aiven sql_require_primary_key=ON).
 */
function prepareStatementsForAiven(array $statements): array
{
    $primaryKeys = [];
    foreach ($statements as $stmt) {
        if (preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+PRIMARY\s+KEY\s*\(([^)]+)\)/is', $stmt, $m)) {
            $primaryKeys[strtolower($m[1])] = trim($m[2]);
        }
    }

    $prepared = [];
    foreach ($statements as $stmt) {
        $upper = strtoupper(ltrim($stmt));
        if (
            str_starts_with($upper, 'START TRANSACTION') ||
            str_starts_with($upper, 'COMMIT') ||
            str_starts_with($upper, 'SET SQL_MODE') ||
            str_starts_with($upper, 'SET TIME_ZONE')
        ) {
            continue;
        }

        if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?\s*\((.*)\)\s*(.*)$/is', $stmt, $m)) {
            $tbl = $m[1];
            $body = $m[2];
            $tail = $m[3];
            $tblLower = strtolower($tbl);
            if (isset($primaryKeys[$tblLower]) && !preg_match('/PRIMARY\s+KEY/i', $body)) {
                $pkCols = $primaryKeys[$tblLower];
                $stmt = "CREATE TABLE `{$tbl}` ({$body}, PRIMARY KEY ({$pkCols})) {$tail}";
            }
        }
        $prepared[] = $stmt;
    }

    return $prepared;
}

// JSON Health Check endpoint
if (isset($_GET['health']) || (isset($_GET['format']) && $_GET['format'] === 'json')) {
    header('Content-Type: application/json; charset=utf-8');
    $health = inspectDatabaseHealth($conn, $dbManager, $expectedTables);
    echo json_encode($health, JSON_PRETTY_PRINT);
    exit;
}

$importResult = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'import_db') {
    $dropExisting = isset($_POST['drop_existing']) && $_POST['drop_existing'] === '1';
    $targetDb = trim((string)($_POST['target_db'] ?? 'osrs_db'));
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $targetDb)) {
        $targetDb = 'osrs_db';
    }
    $logs = [];
    $errors = [];
    $executed = 0;

    if ($dbManager->getDriver() === 'd1') {
        if (!($conn instanceof D1Connection)) {
            $errors[] = 'Cloudflare D1 connection is not active: ' . ($dbManager->getLastError() ?? 'Unknown error');
        } elseif (!is_file($d1SqlFilePath)) {
            $errors[] = 'D1 SQL dump file not found at: ' . $d1SqlFilePath;
        } else {
            $rawSql = file_get_contents($d1SqlFilePath);
            $statements = parseSqlStatements((string)$rawSql);
            foreach ($statements as $stmt) {
                if (!$dropExisting && preg_match('/^DROP\s+TABLE/i', $stmt)) {
                    continue;
                }
                $ok = $conn->executeRaw($stmt);
                if ($ok !== false) {
                    $executed++;
                    if (preg_match('/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
                        $logs[] = "Created D1 table `{$m[1]}`.";
                    } elseif (preg_match('/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
                        $logs[] = "Inserted seed rows into `{$m[1]}`.";
                    }
                } else {
                    $errors[] = "D1 SQL Error ({$conn->errno}): {$conn->error} — Statement: " . substr($stmt, 0, 120);
                }
            }
        }
    } else {
        $setupConn = ($conn instanceof mysqli && !$conn->connect_errno) ? $conn : $dbManager->connectServerOnly();

        if (!($setupConn instanceof mysqli) || $setupConn->connect_errno) {
            $errors[] = 'Database connection is not active: ' . ($dbManager->getLastError() ?? 'Unknown error');
        } elseif (!is_file($sqlFilePath)) {
            $errors[] = 'SQL dump file not found at: ' . $sqlFilePath;
        } else {
            if ($setupConn->query("CREATE DATABASE IF NOT EXISTS `{$targetDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
                $logs[] = "Ensured database `{$targetDb}` exists.";
            } else {
                $errors[] = "Could not create database `{$targetDb}`: {$setupConn->error}";
            }

            if (empty($errors) && !$setupConn->select_db($targetDb)) {
                $errors[] = "Could not select database `{$targetDb}`: {$setupConn->error}";
            }

            $rawSql = empty($errors) ? file_get_contents($sqlFilePath) : false;
            if (empty($errors) && ($rawSql === false || trim($rawSql) === '')) {
                $errors[] = 'SQL dump file is empty or unreadable.';
            } elseif (empty($errors)) {
                $statements = prepareStatementsForAiven(parseSqlStatements($rawSql));

                @$setupConn->query("SET FOREIGN_KEY_CHECKS = 0");
                @$setupConn->query("SET SESSION sql_require_primary_key = 0");
                $logs[] = 'Enabled SET FOREIGN_KEY_CHECKS = 0 for clean import.';

                if ($dropExisting) {
                    foreach (array_reverse($expectedTables) as $tbl) {
                        if ($setupConn->query("DROP TABLE IF EXISTS `{$tbl}`")) {
                            $logs[] = "Dropped existing table `{$tbl}` in `{$targetDb}` (if present).";
                        }
                    }
                }

                foreach ($statements as $stmt) {
                    $ok = @$setupConn->query($stmt);
                    if ($ok) {
                        $executed++;
                        if (preg_match('/^CREATE\s+TABLE\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
                            $logs[] = "Created table `{$m[1]}`.";
                        } elseif (preg_match('/^INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?/i', $stmt, $m)) {
                            $logs[] = "Inserted seed rows into `{$m[1]}`.";
                        }
                    } else {
                        if ($setupConn->errno === 1068) {
                            $executed++;
                            continue;
                        }
                        if (!$dropExisting && $setupConn->errno === 1050) {
                            $logs[] = 'Skipped existing table (already exists).';
                            continue;
                        }
                        $errors[] = "SQL Error ({$setupConn->errno}): {$setupConn->error} — Statement: " . substr($stmt, 0, 120);
                    }
                }

                @$setupConn->query("SET FOREIGN_KEY_CHECKS = 1");
                $logs[] = 'Restored SET FOREIGN_KEY_CHECKS = 1.';
                $dbManager = new DatabaseConnection();
                $conn = $dbManager->connect();
            }
        }
    }

    $importResult = [
        'success' => empty($errors),
        'executed' => $executed,
        'target_db' => ($dbManager->getDriver() === 'd1') ? $dbManager->getDatabase() : $targetDb,
        'logs' => $logs,
        'errors' => $errors,
    ];
}

$health = inspectDatabaseHealth($conn, $dbManager, $expectedTables);
$sharedDefaultDbWarning = (
    $dbManager->getDriver() !== 'd1' &&
    strtolower($health['database'] ?? '') === 'defaultdb' &&
    count($health['tables']) > 10 &&
    !empty($health['missing_tables'])
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aiven DB Setup & Health Check | Online Student Result System</title>
    <link rel="stylesheet" href="assets/plugins/fontawesome-free/css/all.min.css">
    <link rel="stylesheet" href="assets/dist/css/adminlte.min.css">
    <style>
        body { background: #1e293b; color: #f8fafc; min-height: 100vh; padding: 32px 16px; }
        .setup-card { max-width: 900px; margin: 0 auto; background: #ffffff; color: #1e293b; border-radius: 10px; box-shadow: 0 20px 45px rgba(0,0,0,0.35); overflow: hidden; }
        .setup-header { background: linear-gradient(135deg, #0f172a, #1d4ed8); color: #fff; padding: 24px 28px; }
        .setup-body { padding: 26px 28px; }
        .status-pill { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; font-size: 0.85rem; font-weight: 600; }
        .pill-ok { background: #dcfce7; color: #166534; }
        .pill-warn { background: #fef3c7; color: #92400e; }
        .pill-err { background: #fee2e2; color: #991b1b; }
        .log-box { background: #0f172a; color: #e2e8f0; border-radius: 6px; padding: 14px; font-family: monospace; font-size: 0.84rem; max-height: 240px; overflow-y: auto; }
    </style>
</head>
<body>
<div class="setup-card">
    <div class="setup-header d-flex justify-content-between align-items-center flex-wrap">
        <div>
            <h3 class="mb-1 font-weight-bold"><i class="fas fa-database mr-2"></i><?php echo ($health['driver'] ?? 'mysql') === 'd1' ? 'Cloudflare D1 Setup &amp; Health Check' : 'Cloud Database Setup &amp; Health Check'; ?></h3>
            <p class="mb-0 text-light small">Online Student Result Management System — Render + <?php echo ($health['driver'] ?? 'mysql') === 'd1' ? 'Cloudflare D1' : 'MySQL'; ?> Installer</p>
        </div>
        <div class="mt-2 mt-md-0">
            <?php if ($health['status'] === 'ok'): ?>
                <span class="status-pill pill-ok"><i class="fas fa-check-circle"></i> Ready &amp; Verified</span>
            <?php elseif ($health['db_connected']): ?>
                <span class="status-pill pill-warn"><i class="fas fa-exclamation-triangle"></i> Connected (Import Needed)</span>
            <?php else: ?>
                <span class="status-pill pill-err"><i class="fas fa-times-circle"></i> Connection Failed</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="setup-body">
        <?php if ($importResult !== null): ?>
            <div class="alert <?php echo $importResult['success'] ? 'alert-success' : 'alert-danger'; ?>">
                <h5 class="alert-heading mb-1">
                    <?php echo $importResult['success'] ? 'Database Import Successful!' : 'Import Completed with Errors'; ?>
                </h5>
                <p class="mb-2">Executed <strong><?php echo (int)$importResult['executed']; ?></strong> SQL statements from <code>database/osrs_db.sql</code>.</p>
                <?php if (!empty($importResult['errors'])): ?>
                    <ul class="mb-2">
                        <?php foreach ($importResult['errors'] as $err): ?>
                            <li><?php echo htmlspecialchars($err); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (!empty($importResult['logs'])): ?>
                    <div class="log-box">
                        <?php foreach ($importResult['logs'] as $logLine): ?>
                            <div>&gt; <?php echo htmlspecialchars($logLine); ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <h5 class="font-weight-bold mb-3"><i class="fas fa-heartbeat text-primary mr-2"></i>Connection Health Status</h5>
        <div class="table-responsive mb-4">
            <table class="table table-bordered table-sm">
                <tbody>
                    <tr>
                        <th style="width: 30%;">Connection Status</th>
                        <td>
                            <?php if ($health['db_connected']): ?>
                                <span class="badge badge-success">Connected</span>
                            <?php else: ?>
                                <span class="badge badge-danger">Disconnected</span>
                                <span class="text-danger ml-2"><?php echo htmlspecialchars($health['error'] ?? ''); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>MySQL Host &amp; Port</th>
                        <td>
                            <code><?php echo htmlspecialchars($health['host'] . ':' . $health['port']); ?></code>
                            <?php if (($health['env_sources']['host'] ?? 'default') === 'default'): ?>
                                <span class="badge badge-danger ml-2">DB_SERVER not set in Render Environment!</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>MySQL Username &amp; Password</th>
                        <td>
                            <code><?php echo htmlspecialchars($health['username']); ?></code>
                            <?php if (($health['env_sources']['username'] ?? 'default') === 'default'): ?>
                                <span class="badge badge-warning ml-1">DB_USERNAME not set</span>
                            <?php endif; ?>
                            <?php if (($health['env_sources']['password'] ?? 'default') === 'default'): ?>
                                <span class="badge badge-warning ml-1">DB_PASSWORD not set</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Database Name</th>
                        <td><code><?php echo htmlspecialchars($health['database']); ?></code></td>
                    </tr>
                    <tr>
                        <th>SSL Encryption (Aiven)</th>
                        <td>
                            <?php if ($health['ssl_active']): ?>
                                <span class="badge badge-success">Active</span>
                                <small class="text-muted ml-2">Cipher: <?php echo htmlspecialchars($health['ssl_cipher']); ?></small>
                            <?php elseif ($health['ssl_enabled']): ?>
                                <span class="badge badge-warning">SSL Requested (Not Active Yet)</span>
                            <?php else: ?>
                                <span class="badge badge-secondary">Disabled (Local Mode)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>MySQL Server Version</th>
                        <td><?php echo htmlspecialchars($health['server_version'] ?? 'N/A'); ?> <small class="text-muted">(PHP <?php echo htmlspecialchars($health['php_version']); ?>)</small></td>
                    </tr>
                    <tr>
                        <th>Admin User Status</th>
                        <td>
                            <?php if ($health['admin_exists']): ?>
                                <span class="badge badge-success">Verified</span>
                                <span class="ml-2">Username: <code><?php echo htmlspecialchars($health['admin_username']); ?></code></span>
                            <?php else: ?>
                                <span class="badge badge-warning">Not Found</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <h5 class="font-weight-bold mb-3"><i class="fas fa-table text-primary mr-2"></i>Database Tables Status</h5>
        <div class="table-responsive mb-4">
            <table class="table table-striped table-bordered table-sm">
                <thead class="thead-light">
                    <tr>
                        <th>Table Name</th>
                        <th>Status</th>
                        <th>Row Count</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expectedTables as $tbl): ?>
                        <?php $exists = in_array($tbl, $health['tables'], true); ?>
                        <tr>
                            <td><code><?php echo htmlspecialchars($tbl); ?></code></td>
                            <td>
                                <?php if ($exists): ?>
                                    <span class="badge badge-success">Present</span>
                                <?php else: ?>
                                    <span class="badge badge-danger">Missing</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $exists ? (int)($health['table_counts'][$tbl] ?? 0) : '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($sharedDefaultDbWarning): ?>
            <div class="alert alert-warning">
                <strong>Shared Database Detected (<code>defaultdb</code>):</strong>
                <code>defaultdb</code> already contains tables from another project. Click <strong>Create <code>osrs_db</code> &amp; 1-Click Import</strong> below to create a clean dedicated <code>osrs_db</code> database without touching your other project's data!
            </div>
        <?php endif; ?>

        <div class="d-flex flex-wrap align-items-center justify-content-between border-top pt-3">
            <form method="post" class="mb-2 mb-md-0">
                <input type="hidden" name="action" value="import_db">
                <?php if ($dbManager->getDriver() !== 'd1'): ?>
                <div class="form-group mb-2">
                    <label for="target_db" class="small font-weight-bold mb-1">Target Database Name (auto-created if missing):</label>
                    <input type="text" class="form-control form-control-sm" style="max-width: 260px;" id="target_db" name="target_db" value="osrs_db" required>
                </div>
                <?php endif; ?>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="drop_existing" value="1" id="drop_existing" checked>
                    <label class="form-check-label small" for="drop_existing">
                        Drop existing OSRS tables inside target DB before clean import (<code>database/osrs_db.sql</code>)
                    </label>
                </div>
                <button type="submit" class="btn btn-primary" <?php echo (!$health['db_connected'] && !$dbManager->connectServerOnly()) ? 'disabled' : ''; ?>>
                    <i class="fas fa-cloud-upload-alt mr-1"></i> Create DB &amp; 1-Click Import
                </button>
                <a href="db_setup.php?health=1" target="_blank" class="btn btn-outline-secondary ml-2">
                    <i class="fas fa-code mr-1"></i> JSON Health Check
                </a>
            </form>

            <div>
                <a href="login.php" class="btn btn-success btn-lg <?php echo ($health['status'] !== 'ok') ? 'disabled' : ''; ?>">
                    <i class="fas fa-sign-in-alt mr-1"></i> Go to Admin Login
                </a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
