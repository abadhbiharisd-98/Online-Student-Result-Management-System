<?php
/**
 * Database Connection Manager for Render + Cloudflare D1 (SQLite REST API) & MySQL fallback
 */

mysqli_report(MYSQLI_REPORT_OFF);
require_once __DIR__ . '/d1_driver.php';

if (!function_exists('is_db_conn')) {
    function is_db_conn($c): bool
    {
        return ($c instanceof mysqli && !$c->connect_errno)
            || ($c instanceof D1Connection && $c->connect_errno === 0);
    }
}

if (!function_exists('is_db_result')) {
    function is_db_result($r): bool
    {
        return ($r instanceof mysqli_result) || ($r instanceof D1Result);
    }
}

if (!class_exists('DatabaseConnection')) {
    class DatabaseConnection
    {
        private string $driver = 'mysql';
        private string $cfAccountId = '';
        private string $cfDatabaseId = '';
        private string $cfApiToken = '';

        private string $host;
        private int $port;
        private string $username;
        private string $password;
        private string $database;
        private bool $useSsl;
        private ?string $sslCa;
        private string $baseUrl;
        private array $envSources = [];
        /** @var mysqli|D1Connection|null */
        private $conn = null;
        private ?string $lastError = null;
        private ?int $lastErrno = null;

        public function __construct()
        {
            $this->cfAccountId  = $this->readFirstEnv(['CF_ACCOUNT_ID', 'CLOUDFLARE_ACCOUNT_ID'], '');
            $this->cfDatabaseId = $this->readFirstEnv(['CF_D1_DATABASE_ID', 'CLOUDFLARE_D1_DATABASE_ID'], '');
            $this->cfApiToken   = $this->readFirstEnv(['CF_API_TOKEN', 'CLOUDFLARE_API_TOKEN'], '');

            $forcedDriver = strtolower(trim($this->readFirstEnv(['DB_DRIVER'], '')));
            if ($forcedDriver === 'd1' || ($forcedDriver !== 'mysql' && $this->cfAccountId !== '' && $this->cfDatabaseId !== '' && $this->cfApiToken !== '')) {
                $this->driver = 'd1';
                $this->host = 'api.cloudflare.com';
                $this->port = 443;
                $this->username = 'cloudflare-d1';
                $this->password = '';
                $this->database = $this->cfDatabaseId !== '' ? $this->cfDatabaseId : 'not-set';
                $this->useSsl = true;
                $this->sslCa = null;
                $this->envSources = [
                    'driver' => 'cloudflare-d1',
                    'CF_ACCOUNT_ID' => $this->cfAccountId !== '' ? 'set' : 'missing',
                    'CF_D1_DATABASE_ID' => $this->cfDatabaseId !== '' ? 'set' : 'missing',
                    'CF_API_TOKEN' => $this->cfApiToken !== '' ? 'set' : 'missing',
                ];
                $this->baseUrl = $this->resolveBaseUrl();
                if (!defined('BASE_URL')) {
                    define('BASE_URL', $this->baseUrl);
                }
                return;
            }

            $this->driver = 'mysql';
            $uri = $this->readFirstEnv(['DATABASE_URL', 'MYSQL_URL', 'AIVEN_MYSQL_URI', 'DB_URL'], '');
            $parsed = [];
            if ($uri !== '') {
                $parts = @parse_url($uri);
                if (is_array($parts)) {
                    $parsed = $parts;
                    $this->envSources['uri'] = true;
                }
            }

            $this->host     = $this->resolveEnvOrParsed(['DB_SERVER', 'DB_HOST', 'MYSQL_HOST'], $parsed['host'] ?? null, 'localhost', 'host');
            $this->port     = (int)$this->resolveEnvOrParsed(['DB_PORT', 'MYSQL_PORT'], isset($parsed['port']) ? (string)$parsed['port'] : null, '3306', 'port');
            $this->username = $this->resolveEnvOrParsed(['DB_USERNAME', 'DB_USER', 'MYSQL_USER'], isset($parsed['user']) ? urldecode($parsed['user']) : null, 'root', 'username');
            $this->password = $this->resolveEnvOrParsed(['DB_PASSWORD', 'DB_PASS', 'MYSQL_PASSWORD'], isset($parsed['pass']) ? urldecode($parsed['pass']) : null, '', 'password');

            $parsedDb = isset($parsed['path']) ? ltrim((string)$parsed['path'], '/') : null;
            if ($parsedDb === '') {
                $parsedDb = null;
            }
            $this->database = $this->resolveEnvOrParsed(['DB_NAME', 'DB_DATABASE', 'MYSQL_DATABASE'], $parsedDb, 'osrs_db', 'database');

            $this->sslCa    = $this->readEnvNullable('DB_SSL_CA');
            $this->baseUrl  = $this->resolveBaseUrl();

            $sslEnv = strtolower(trim($this->readFirstEnv(['DB_SSL', 'MYSQL_SSL'], '')));
            if (in_array($sslEnv, ['1', 'true', 'yes', 'on', 'required'], true)) {
                $this->useSsl = true;
            } elseif (in_array($sslEnv, ['0', 'false', 'no', 'off', 'disabled'], true)) {
                $this->useSsl = false;
            } elseif (isset($parsed['query']) && stripos($parsed['query'], 'ssl-mode=REQUIRED') !== false) {
                $this->useSsl = true;
            } else {
                $this->useSsl = !in_array(strtolower($this->host), ['localhost', '127.0.0.1', '::1'], true);
            }

            if (!defined('BASE_URL')) {
                define('BASE_URL', $this->baseUrl);
            }
        }

        private function readEnv(string $key, string $default = ''): string
        {
            $val = getenv($key);
            if ($val !== false && $val !== '') {
                return (string)$val;
            }
            if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
                return (string)$_ENV[$key];
            }
            if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
                return (string)$_SERVER[$key];
            }
            return $default;
        }

        private function readFirstEnv(array $keys, string $default = ''): string
        {
            foreach ($keys as $key) {
                $val = $this->readEnv($key, '');
                if ($val !== '') {
                    return $val;
                }
            }
            return $default;
        }

        private function resolveEnvOrParsed(array $keys, ?string $parsedVal, string $default, string $label): string
        {
            foreach ($keys as $key) {
                $val = $this->readEnv($key, '');
                if ($val !== '') {
                    $this->envSources[$label] = $key;
                    return $val;
                }
            }
            if ($parsedVal !== null && $parsedVal !== '') {
                $this->envSources[$label] = 'DATABASE_URL';
                return $parsedVal;
            }
            $this->envSources[$label] = 'default';
            return $default;
        }

        private function readEnvNullable(string $key): ?string
        {
            $val = $this->readEnv($key, '');
            return $val !== '' ? $val : null;
        }

        private function resolveBaseUrl(): string
        {
            $envBase = trim($this->readEnv('BASE_URL', ''));
            if ($envBase !== '') {
                return rtrim($envBase, '/');
            }

            $proto = 'http';
            if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
                $proto = strtolower(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]);
            } elseif (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
                $proto = 'https';
            }

            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $host = preg_replace('/:10000$/', '', $host);

            return $proto . '://' . $host;
        }

        public function connect()
        {
            if (is_db_conn($this->conn)) {
                return $this->conn;
            }

            if ($this->driver === 'd1') {
                if ($this->cfAccountId === '' || $this->cfDatabaseId === '' || $this->cfApiToken === '') {
                    $this->lastErrno = 401;
                    $this->lastError = 'Cloudflare D1 environment variables (CF_ACCOUNT_ID, CF_D1_DATABASE_ID, CF_API_TOKEN) are incomplete.';
                    return null;
                }
                $d1 = new D1Connection($this->cfAccountId, $this->cfDatabaseId, $this->cfApiToken);
                if (!$d1->ping()) {
                    $this->lastErrno = $d1->errno ?: 500;
                    $this->lastError = $d1->error ?: 'Failed to reach Cloudflare D1 API.';
                    return null;
                }
                $this->conn = $d1;
                return $this->conn;
            }

            $mysqli = mysqli_init();
            if (!$mysqli) {
                $this->lastError = 'mysqli_init() failed.';
                return null;
            }

            $mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);

            $flags = 0;
            if ($this->useSsl) {
                $caPath = null;
                if ($this->sslCa !== null) {
                    if (str_contains($this->sslCa, 'BEGIN CERTIFICATE')) {
                        $tmpCa = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'aiven_mysql_ca.pem';
                        @file_put_contents($tmpCa, $this->sslCa);
                        if (is_file($tmpCa)) {
                            $caPath = $tmpCa;
                        }
                    } elseif (is_file($this->sslCa)) {
                        $caPath = $this->sslCa;
                    }
                }

                if ($caPath !== null) {
                    $mysqli->ssl_set(null, null, $caPath, null, null);
                    $flags = MYSQLI_CLIENT_SSL;
                } else {
                    if (defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                        $mysqli->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
                    }
                    $mysqli->ssl_set(null, null, null, null, null);
                    $flags = MYSQLI_CLIENT_SSL;
                    if (defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
                        $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
                    }
                }
            }

            try {
                $ok = @$mysqli->real_connect(
                    $this->host,
                    $this->username,
                    $this->password,
                    $this->database,
                    $this->port,
                    null,
                    $flags
                );
            } catch (\Throwable $e) {
                $this->lastErrno = (int)$e->getCode();
                $this->lastError = $e->getMessage();
                return null;
            }

            if (!$ok || $mysqli->connect_errno) {
                $this->lastErrno = $mysqli->connect_errno;
                $this->lastError = $mysqli->connect_error ?: 'Database connection failed.';
                return null;
            }

            @$mysqli->set_charset('utf8mb4');

            if (strtolower($this->database) === 'defaultdb') {
                $chkClasses = @$mysqli->query("SHOW TABLES LIKE 'classes'");
                $hasClasses = ($chkClasses && $chkClasses instanceof mysqli_result && $chkClasses->num_rows > 0);
                if (!$hasClasses) {
                    $chkOsrsDb = @$mysqli->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = 'osrs_db'");
                    if ($chkOsrsDb && $chkOsrsDb instanceof mysqli_result && $chkOsrsDb->num_rows > 0) {
                        if (@$mysqli->select_db('osrs_db')) {
                            $this->database = 'osrs_db';
                        }
                    }
                }
            }

            $this->conn = $mysqli;
            return $this->conn;
        }

        public function connectServerOnly(): ?mysqli
        {
            if ($this->driver === 'd1') {
                return null;
            }
            $mysqli = mysqli_init();
            if (!$mysqli) {
                return null;
            }
            $mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
            $flags = 0;
            if ($this->useSsl) {
                if (defined('MYSQLI_OPT_SSL_VERIFY_SERVER_CERT')) {
                    $mysqli->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, false);
                }
                $mysqli->ssl_set(null, null, null, null, null);
                $flags = MYSQLI_CLIENT_SSL;
                if (defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT')) {
                    $flags |= MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
                }
            }
            try {
                $ok = @$mysqli->real_connect($this->host, $this->username, $this->password, '', $this->port, null, $flags);
                if ($ok && !$mysqli->connect_errno) {
                    @$mysqli->set_charset('utf8mb4');
                    return $mysqli;
                }
            } catch (\Throwable $e) {
                return null;
            }
            return null;
        }

        public function getDriver(): string { return $this->driver; }
        public function getHost(): string { return $this->host; }
        public function getPort(): int { return $this->port; }
        public function getDatabase(): string { return $this->database; }
        public function getUsername(): string { return $this->username; }
        public function isSslEnabled(): bool { return $this->useSsl; }
        public function getBaseUrl(): string { return $this->baseUrl; }
        public function getEnvSources(): array { return $this->envSources; }
        public function getLastError(): ?string { return $this->lastError; }
        public function getLastErrno(): ?int { return $this->lastErrno; }
    }
}

if (!isset($dbManager) || !($dbManager instanceof DatabaseConnection)) {
    $dbManager = new DatabaseConnection();
}

if (!is_db_conn($conn ?? null)) {
    $conn = $dbManager->connect();
}

$db_connected = is_db_conn($conn);
$db_error     = $db_connected ? null : ($dbManager->getLastError() ?? 'Unable to connect to database.');
