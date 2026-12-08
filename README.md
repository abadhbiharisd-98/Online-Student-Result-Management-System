# Online Student Result Management System (Render + Aiven MySQL Ready)

A PHP 8.2 / MySQLi web application for managing classes, subjects, students, and academic results, upgraded for **Docker deployment on Render** and **SSL-enforced Aiven Cloud MySQL**.

---

## Live Application URL

- **Render Web Service URL:** `https://online-student-result-management-system.onrender.com`
- **1-Click DB Installer:** `https://online-student-result-management-system.onrender.com/db_setup.php`
- **Health Check Endpoint (JSON):** `https://online-student-result-management-system.onrender.com/db_setup.php?health=1`
- **Admin Login Page:** `https://online-student-result-management-system.onrender.com/login.php`

---

## Default Credentials

### Admin Access
- **Username:** `admin`
- **Password:** `admin123`

### Sample Student IDs (from `osrs/database/osrs_db.sql`)
- `62314` — John D Smith
- `1415` — Claire G Blake

---

## Aiven Cloud MySQL Environment Variables (Render)

Configure these environment variables in your Render Web Service (or during `render.yaml` Blueprint creation):

| Variable | Example / Default | Description |
| --- | --- | --- |
| `DB_SERVER` | `mysql-xxxx.aivencloud.com` | Aiven MySQL hostname |
| `DB_PORT` | `26284` | Aiven MySQL custom 5-digit port |
| `DB_USERNAME` | `avnadmin` | Aiven MySQL username |
| `DB_PASSWORD` | `<your-aiven-password>` | Aiven MySQL password |
| `DB_NAME` | `defaultdb` | Target database name in Aiven |
| `DB_SSL` | `true` | Enables `mysqli_init()` + `MYSQLI_CLIENT_SSL` |
| `BASE_URL` | `https://online-student-result-management-system.onrender.com` | Public HTTPS URL of your Render app |

*(Optional)* `DB_SSL_CA`: Path or PEM contents of Aiven CA certificate if strict CA verification is desired.

---

## Deployment & Setup Guide

### 1. Create Aiven Cloud MySQL Service
1. Log in to [Aiven Console](https://console.aiven.io/) and create a **MySQL** service.
2. Copy the **Host**, **Port** (e.g., `26284`), **User** (`avnadmin`), **Password**, and **Database Name** (`defaultdb`).

### 2. Deploy on Render using `render.yaml` / `Dockerfile`
1. Push this repository to GitHub (branch `main`).
2. In [Render Dashboard](https://dashboard.render.com/), click **New +** -> **Blueprint** (or **Web Service** -> Docker) and connect `Online-Student-Result-Management-System`.
3. Fill in the environment variables (`DB_SERVER`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`, `DB_NAME`, `DB_SSL=true`, `BASE_URL`).
4. Deploy the service. Render builds the `php:8.2-apache` Docker image, binds Apache dynamically to `$PORT`, and applies reverse-proxy safe settings (`UseCanonicalName Off`, `UseCanonicalPhysicalPort Off`, `AllowOverride All`).

### 3. Import Database in 1 Click
1. Open `<LIVE_URL>/db_setup.php` in your browser.
2. Verify the **Connection Health Status** shows **Connected** with **SSL Encryption Active**.
3. Click **1-Click Import Database** to import `osrs/database/osrs_db.sql` (automatically handles `SET FOREIGN_KEY_CHECKS=0` and Aiven's `sql_require_primary_key=ON`).
4. Click **Go to Admin Login** and sign in with `admin` / `admin123`.

---

## Key Upgrades Implemented

- **PHP 8.2 & Safe Initialization (`osrs/db_connect.php`):** `DatabaseConnection` initializes configuration inside `__construct()`, reads Render env vars, supports 5-digit ports, enables MySQLi SSL (`MYSQLI_CLIENT_SSL`), and disables strict exception crashes on empty databases.
- **Empty-DB & Null-Check Guards:** Updated `index.php`, `login.php`, `student_results.php`, `admin_class.php`, and list/manage views to check `if ($qry && $qry instanceof mysqli_result)` before reading results.
- **Render Reverse Proxy & Port 10000 Fix:** `Dockerfile`, `start.sh`, and `osrs/.htaccess` configure Apache on dynamic `$PORT`, disable canonical port leakage (`:10000`), and use direct file routing (`login.php`, `index.php?page=home`).
- **Original Backups Preserved:** Every modified PHP file has a `.original` backup alongside it inside `osrs/`.
