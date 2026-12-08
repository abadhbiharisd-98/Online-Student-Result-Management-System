/**
 * Node.js Aiven Cloud MySQL Database Creator & Importer for OSRS
 *
 * Usage:
 *   DB_PASS="your-aiven-password" node setup_db.js
 *   or:
 *   node setup_db.js --host=mysql-32d19a6e-abadhbihari-33eb.f.aivencloud.com --port=12893 --user=avnadmin --pass=YOUR_PASS --db=osrs_db
 */

const fs = require('fs');
const path = require('path');
const mysql = require('mysql2/promise');

function getArg(name) {
  const prefix = `--${name}=`;
  const found = process.argv.find((a) => a.startsWith(prefix));
  return found ? found.slice(prefix.length) : undefined;
}

function parseSqlStatements(sqlContent) {
  const lines = sqlContent.split(/\r\n|\n|\r/);
  const cleanLines = lines.filter((line) => {
    const t = line.trimStart();
    return t !== '' && !t.startsWith('--') && !t.startsWith('#');
  });
  const sql = cleanLines.join('\n');

  const statements = [];
  let buffer = '';
  let inSingle = false;
  let inDouble = false;
  let inBacktick = false;
  let inBlockComment = false;

  for (let i = 0; i < sql.length; i++) {
    const ch = sql[i];
    const next = i + 1 < sql.length ? sql[i + 1] : '';

    if (inBlockComment) {
      if (ch === '*' && next === '/') {
        inBlockComment = false;
        i++;
      }
      continue;
    }

    if (!inSingle && !inDouble && !inBacktick && ch === '/' && next === '*') {
      inBlockComment = true;
      i++;
      continue;
    }

    if (ch === '\\' && (inSingle || inDouble)) {
      buffer += ch + next;
      i++;
      continue;
    }

    if (ch === "'" && !inDouble && !inBacktick) {
      if (inSingle && next === "'") {
        buffer += "''";
        i++;
        continue;
      }
      inSingle = !inSingle;
      buffer += ch;
      continue;
    }

    if (ch === '"' && !inSingle && !inBacktick) {
      inDouble = !inDouble;
      buffer += ch;
      continue;
    }

    if (ch === '`' && !inSingle && !inDouble) {
      inBacktick = !inBacktick;
      buffer += ch;
      continue;
    }

    if (ch === ';' && !inSingle && !inDouble && !inBacktick) {
      const stmt = buffer.trim();
      if (stmt) statements.push(stmt);
      buffer = '';
      continue;
    }

    buffer += ch;
  }

  const tail = buffer.trim();
  if (tail) statements.push(tail);
  return statements;
}

function prepareStatementsForAiven(statements) {
  const primaryKeys = {};
  for (const stmt of statements) {
    const m = stmt.match(/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+PRIMARY\s+KEY\s*\(([^)]+)\)/is);
    if (m) {
      primaryKeys[m[1].toLowerCase()] = m[2].trim();
    }
  }

  const prepared = [];
  for (const stmt of statements) {
    const upper = stmt.trimStart().toUpperCase();
    if (
      upper.startsWith('START TRANSACTION') ||
      upper.startsWith('COMMIT') ||
      upper.startsWith('SET SQL_MODE') ||
      upper.startsWith('SET TIME_ZONE')
    ) {
      continue;
    }

    const cm = stmt.match(/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?\s*\((.*)\)\s*(.*)$/is);
    if (cm) {
      const tbl = cm[1];
      const body = cm[2];
      const tail = cm[3];
      const pk = primaryKeys[tbl.toLowerCase()];
      if (pk && !/PRIMARY\s+KEY/i.test(body)) {
        prepared.push(`CREATE TABLE \`${tbl}\` (${body}, PRIMARY KEY (${pk})) ${tail}`);
        continue;
      }
    }
    prepared.push(stmt);
  }
  return prepared;
}

async function main() {
  const host = getArg('host') || process.env.DB_HOST || process.env.DB_SERVER || 'mysql-32d19a6e-abadhbihari-33eb.f.aivencloud.com';
  const port = Number(getArg('port') || process.env.DB_PORT || 12893);
  const user = getArg('user') || process.env.DB_USER || process.env.DB_USERNAME || 'avnadmin';
  const password = getArg('pass') || process.env.DB_PASS || process.env.DB_PASSWORD || '';
  const targetDb = getArg('db') || process.env.DB_NAME || 'osrs_db';

  if (!password) {
    console.error('Error: Aiven MySQL password is required. Pass via DB_PASS env var or --pass=...');
    process.exit(1);
  }

  const sqlPath = path.join(__dirname, 'osrs', 'database', 'osrs_db.sql');
  if (!fs.existsSync(sqlPath)) {
    console.error(`Error: SQL file not found at ${sqlPath}`);
    process.exit(1);
  }

  console.log(`Connecting to Aiven MySQL ${host}:${port} as ${user} (SSL enabled)...`);
  const conn = await mysql.createConnection({
    host,
    port,
    user,
    password,
    ssl: { rejectUnauthorized: false },
    connectTimeout: 15000,
  });

  try {
    await conn.query(`CREATE DATABASE IF NOT EXISTS \`${targetDb}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`);
    await conn.changeUser({ database: targetDb });
    console.log(`Database \`${targetDb}\` is ready.`);

    await conn.query('SET FOREIGN_KEY_CHECKS = 0');
    try {
      await conn.query('SET SESSION sql_require_primary_key = 0');
    } catch (_) {
      // Ignore if session variable is restricted; CREATE TABLE statements already include inline PKs
    }

    const expectedTables = ['classes', 'results', 'result_items', 'students', 'subjects', 'system_settings', 'users'];
    for (const tbl of [...expectedTables].reverse()) {
      await conn.query(`DROP TABLE IF EXISTS \`${tbl}\``);
    }

    const rawSql = fs.readFileSync(sqlPath, 'utf8');
    const statements = prepareStatementsForAiven(parseSqlStatements(rawSql));

    let executed = 0;
    for (const stmt of statements) {
      try {
        await conn.query(stmt);
        executed++;
      } catch (err) {
        if (err && err.errno === 1068) {
          executed++;
          continue;
        }
        throw err;
      }
    }

    await conn.query('SET FOREIGN_KEY_CHECKS = 1');

    const [tables] = await conn.query('SHOW TABLES');
    const [admins] = await conn.query("SELECT id, username, firstname, lastname, type FROM users WHERE username = 'admin'");

    console.log(`Import complete! Executed ${executed} statements.`);
    console.log('Tables in', targetDb + ':', tables.map((r) => Object.values(r)[0]).join(', '));
    console.log('Admin user verified:', admins.length > 0 ? admins[0] : 'NOT FOUND');
  } finally {
    await conn.end();
  }
}

main().catch((err) => {
  console.error('Setup failed:', err.message || err);
  process.exit(1);
});
