<?php
/**
 * Cloudflare D1 (SQLite over REST API) MySQLi-Compatible Driver for PHP 8.x
 */

if (!class_exists('D1Result')) {
    class D1Result
    {
        public int $num_rows = 0;
        private array $rows = [];
        private int $cursor = 0;

        public function __construct(array $rows = [])
        {
            $this->rows = array_values($rows);
            $this->num_rows = count($this->rows);
        }

        public function fetch_assoc(): ?array
        {
            if ($this->cursor >= $this->num_rows) {
                return null;
            }
            $row = $this->rows[$this->cursor++];
            return is_array($row) ? $row : null;
        }

        public function fetch_row(): ?array
        {
            $assoc = $this->fetch_assoc();
            return $assoc !== null ? array_values($assoc) : null;
        }

        public function fetch_array(int $mode = MYSQLI_BOTH): ?array
        {
            $assoc = $this->fetch_assoc();
            if ($assoc === null) {
                return null;
            }
            if ($mode === MYSQLI_ASSOC) {
                return $assoc;
            }
            if ($mode === MYSQLI_NUM) {
                return array_values($assoc);
            }
            $both = [];
            $i = 0;
            foreach ($assoc as $k => $v) {
                $both[$i++] = $v;
                $both[$k] = $v;
            }
            return $both;
        }

        public function data_seek(int $offset = 0): bool
        {
            if ($offset < 0 || $offset >= $this->num_rows) {
                $this->cursor = 0;
                return false;
            }
            $this->cursor = $offset;
            return true;
        }
    }
}

if (!class_exists('D1Connection')) {
    class D1Connection
    {
        private string $accountId;
        private string $databaseId;
        private string $apiToken;
        private string $endpoint;

        public int $connect_errno = 0;
        public string $connect_error = '';
        public int $errno = 0;
        public string $error = '';
        public int $insert_id = 0;
        public int $affected_rows = 0;
        public string $server_info = 'Cloudflare D1 (SQLite)';

        public function __construct(string $accountId, string $databaseId, string $apiToken)
        {
            $this->accountId = $accountId;
            $this->databaseId = $databaseId;
            $this->apiToken = $apiToken;
            $this->endpoint = "https://api.cloudflare.com/client/v4/accounts/{$accountId}/d1/database/{$databaseId}/query";
        }

        public function ping(): bool
        {
            $res = $this->executeRaw("SELECT 1 AS ok");
            return $res !== false;
        }

        public function real_escape_string(string $val): string
        {
            return str_replace(["\0", "'"], ["", "''"], $val);
        }

        public function set_charset(string $charset): bool
        {
            return true;
        }

        public function close(): bool
        {
            return true;
        }

        public function query(string $sql)
        {
            $translated = $this->translateMysqlToSqlite($sql);
            return $this->executeRaw($translated);
        }

        public function executeRaw(string $sql, array $params = [])
        {
            $this->errno = 0;
            $this->error = '';

            if (!function_exists('curl_init')) {
                $this->errno = 500;
                $this->error = 'PHP curl extension is required for Cloudflare D1.';
                return false;
            }

            $payload = ['sql' => $sql];
            if (!empty($params)) {
                $payload['params'] = $params;
            }

            $ch = curl_init($this->endpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $this->apiToken,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS => json_encode($payload),
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
            ]);

            $body = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($body === false) {
                $this->errno = 2002;
                $this->error = 'Cloudflare D1 HTTP error: ' . $curlErr;
                return false;
            }

            $decoded = json_decode($body, true);
            if (!is_array($decoded) || empty($decoded['success'])) {
                $errMsg = $decoded['errors'][0]['message'] ?? ("HTTP {$httpCode}: Unexpected D1 API response");
                $errCode = (int)($decoded['errors'][0]['code'] ?? $httpCode);
                $this->errno = $errCode ?: 1;
                $this->error = (string)$errMsg;
                return false;
            }

            $first = $decoded['result'][0] ?? [];
            $meta = $first['meta'] ?? [];
            $this->insert_id = (int)($meta['last_row_id'] ?? 0);
            $this->affected_rows = (int)($meta['changes'] ?? 0);

            $upper = strtoupper(ltrim($sql));
            $isRead = str_starts_with($upper, 'SELECT')
                || str_starts_with($upper, 'PRAGMA')
                || str_starts_with($upper, 'WITH')
                || str_starts_with($upper, 'EXPLAIN');

            if ($isRead) {
                return new D1Result($first['results'] ?? []);
            }

            return true;
        }

        private function translateMysqlToSqlite(string $sql): string
        {
            $trimmed = trim($sql);

            // SHOW TABLES / SHOW TABLES LIKE '...'
            if (preg_match("/^SHOW\s+TABLES\s+LIKE\s+'([^']+)'\s*;?$/i", $trimmed, $m)) {
                $tbl = $this->real_escape_string($m[1]);
                return "SELECT name FROM sqlite_master WHERE type='table' AND name='{$tbl}'";
            }
            if (preg_match("/^SHOW\s+TABLES\s*;?$/i", $trimmed)) {
                return "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%' ORDER BY name";
            }

            // Translate md5('literal') -> computed MD5 hex string
            $translated = preg_replace_callback(
                "/\bmd5\s*\(\s*'([^']*)'\s*\)/i",
                function ($m) {
                    $raw = str_replace("''", "'", $m[1]);
                    return "'" . md5($raw) . "'";
                },
                $trimmed
            );

            // Translate unix_timestamp(col) -> CAST(strftime('%s', col) AS INTEGER)
            $translated = preg_replace(
                "/\bunix_timestamp\s*\(\s*([^)]+)\s*\)/i",
                "CAST(strftime('%s', $1) AS INTEGER)",
                $translated
            );

            // Translate CONCAT(...) -> (COALESCE(a,'') || COALESCE(b,'') ...)
            $translated = $this->translateConcat($translated);

            // Translate MySQL "INSERT INTO tbl SET col=val, ..." -> "INSERT INTO tbl (col, ...) VALUES (val, ...)"
            $translated = $this->translateInsertSet($translated);

            // Replace MySQL NOW() / current_timestamp()
            $translated = preg_replace("/\bNOW\s*\(\s*\)/i", "CURRENT_TIMESTAMP", $translated);
            $translated = preg_replace("/\bcurrent_timestamp\s*\(\s*\)/i", "CURRENT_TIMESTAMP", $translated);

            return $translated;
        }

        private function translateConcat(string $sql): string
        {
            $offset = 0;
            while (preg_match('/\bconcat\s*\(/i', $sql, $m, PREG_OFFSET_CAPTURE, $offset)) {
                $start = $m[0][1];
                $openParen = $start + strlen($m[0][0]) - 1;
                $closeParen = $this->findMatchingParen($sql, $openParen);
                if ($closeParen === -1) {
                    break;
                }
                $inner = substr($sql, $openParen + 1, $closeParen - $openParen - 1);
                $args = $this->splitTopLevelComma($inner);
                $parts = [];
                foreach ($args as $arg) {
                    $a = trim($arg);
                    if (str_starts_with($a, "'") && str_ends_with($a, "'")) {
                        $parts[] = $a;
                    } else {
                        $parts[] = "COALESCE({$a}, '')";
                    }
                }
                $replacement = '(' . implode(' || ', $parts) . ')';
                $sql = substr($sql, 0, $start) . $replacement . substr($sql, $closeParen + 1);
                $offset = $start + strlen($replacement);
            }
            return $sql;
        }

        private function translateInsertSet(string $sql): string
        {
            if (!preg_match('/^\s*INSERT\s+INTO\s+`?([a-zA-Z0-9_]+)`?\s+SET\s+(.*)$/is', $sql, $m)) {
                return $sql;
            }
            $table = $m[1];
            $assignStr = rtrim($m[2], "; \t\n\r");
            $pairs = $this->splitTopLevelComma($assignStr);

            $cols = [];
            $vals = [];
            foreach ($pairs as $pair) {
                $eqPos = $this->findTopLevelEquals($pair);
                if ($eqPos === -1) {
                    continue;
                }
                $col = trim(substr($pair, 0, $eqPos));
                $col = trim($col, '` ');
                $val = trim(substr($pair, $eqPos + 1));
                $cols[] = "`{$col}`";
                $vals[] = $val;
            }

            if (empty($cols)) {
                return $sql;
            }

            return "INSERT INTO `{$table}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
        }

        private function findMatchingParen(string $str, int $openIdx): int
        {
            $len = strlen($str);
            $depth = 0;
            $inSingle = false;
            $inDouble = false;

            for ($i = $openIdx; $i < $len; $i++) {
                $ch = $str[$i];
                if ($ch === '\\' && ($inSingle || $inDouble)) {
                    $i++;
                    continue;
                }
                if ($ch === "'" && !$inDouble) {
                    if ($inSingle && $i + 1 < $len && $str[$i + 1] === "'") {
                        $i++;
                        continue;
                    }
                    $inSingle = !$inSingle;
                    continue;
                }
                if ($ch === '"' && !$inSingle) {
                    $inDouble = !$inDouble;
                    continue;
                }
                if (!$inSingle && !$inDouble) {
                    if ($ch === '(') {
                        $depth++;
                    } elseif ($ch === ')') {
                        $depth--;
                        if ($depth === 0) {
                            return $i;
                        }
                    }
                }
            }
            return -1;
        }

        private function splitTopLevelComma(string $str): array
        {
            $parts = [];
            $len = strlen($str);
            $depth = 0;
            $inSingle = false;
            $inDouble = false;
            $buf = '';

            for ($i = 0; $i < $len; $i++) {
                $ch = $str[$i];
                if ($ch === '\\' && ($inSingle || $inDouble)) {
                    $buf .= $ch . ($i + 1 < $len ? $str[$i + 1] : '');
                    $i++;
                    continue;
                }
                if ($ch === "'" && !$inDouble) {
                    if ($inSingle && $i + 1 < $len && $str[$i + 1] === "'") {
                        $buf .= "''";
                        $i++;
                        continue;
                    }
                    $inSingle = !$inSingle;
                    $buf .= $ch;
                    continue;
                }
                if ($ch === '"' && !$inSingle) {
                    $inDouble = !$inDouble;
                    $buf .= $ch;
                    continue;
                }
                if (!$inSingle && !$inDouble) {
                    if ($ch === '(') {
                        $depth++;
                    } elseif ($ch === ')') {
                        $depth--;
                    } elseif ($ch === ',' && $depth === 0) {
                        $parts[] = $buf;
                        $buf = '';
                        continue;
                    }
                }
                $buf .= $ch;
            }
            if (trim($buf) !== '') {
                $parts[] = $buf;
            }
            return $parts;
        }

        private function findTopLevelEquals(string $str): int
        {
            $len = strlen($str);
            $inSingle = false;
            $inDouble = false;
            $depth = 0;
            for ($i = 0; $i < $len; $i++) {
                $ch = $str[$i];
                if ($ch === "'" && !$inDouble) {
                    $inSingle = !$inSingle;
                } elseif ($ch === '"' && !$inSingle) {
                    $inDouble = !$inDouble;
                } elseif (!$inSingle && !$inDouble) {
                    if ($ch === '(') $depth++;
                    elseif ($ch === ')') $depth--;
                    elseif ($ch === '=' && $depth === 0) return $i;
                }
            }
            return -1;
        }
    }
}
