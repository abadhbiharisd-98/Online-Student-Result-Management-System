# Online Student Result Management System (Render + Cloudflare D1 Ready)

A PHP 8.2 web application for managing classes, subjects, students, and academic results, upgraded for **Docker deployment on Render** and **Cloudflare D1 (SQLite over REST API)** (with optional MySQL fallback).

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

### Sample Student IDs (from `osrs/database/osrs_d1.sql`)
- `62314` — John D Smith
- `1415` — Claire G Blake

---

## Cloudflare D1 Environment Variables (Render)

Configure these environment variables in your Render Web Service (**Environment** tab):

| Variable | Description |
| --- | --- |
| `CF_API_TOKEN` | Cloudflare API Token with D1 Edit permission |
| `CF_ACCOUNT_ID` | Your Cloudflare Account ID |
| `CF_D1_DATABASE_ID` | Your Cloudflare D1 Database UUID (`online-student-result-management-system`) |
| `BASE_URL` | `https://online-student-result-management-system.onrender.com` |

*(Note: When `CF_API_TOKEN`, `CF_ACCOUNT_ID`, and `CF_D1_DATABASE_ID` are set, `osrs/db_connect.php` automatically activates the Cloudflare D1 driver (`osrs/d1_driver.php`).)*

---

## Deployment & Migration Guide

1. Create a Cloudflare D1 database (e.g., `online-student-result-management-system`) and generate a Cloudflare API Token with **D1 Edit** access.
2. Add `CF_API_TOKEN`, `CF_ACCOUNT_ID`, `CF_D1_DATABASE_ID`, and `BASE_URL` in Render Dashboard -> **Environment**.
3. Open `<LIVE_URL>/db_setup.php` to verify Cloudflare D1 connection health or click **Create DB & 1-Click Import** to seed `osrs/database/osrs_d1.sql`.
4. Log in at `<LIVE_URL>/login.php` with `admin` / `admin123`.
