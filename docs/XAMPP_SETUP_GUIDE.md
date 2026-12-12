# XAMPP Installation & Deployment Guide

## Prerequisites
- **XAMPP** with **PHP 8.1+** (verified on XAMPP PHP 8.2.4)
- **MySQL / MariaDB** (running on `127.0.0.1:3306`)
- **Apache** with `mod_rewrite` enabled (default in XAMPP)

## Step 1: Place Project in XAMPP (or Serve Directly)
Option A — **XAMPP Apache `htdocs`**:
```bash
ln -s "/Users/aaditya/Desktop/Internship Drishay soln" /Applications/XAMPP/xamppfiles/htdocs/drishya-events
```
Then open: `http://localhost/drishya-events/public/` (or `http://localhost/drishya-events/`).

Option B — **CodeIgniter Built-in Server** (using XAMPP PHP & MySQL):
```bash
/Applications/XAMPP/xamppfiles/bin/php spark serve
```
Then open: `http://localhost:8080/`.

## Step 2: Configure `.env`
The `.env` file is pre-configured for XAMPP defaults:
```ini
CI_ENVIRONMENT = development
database.default.hostname = 127.0.0.1
database.default.database = drishya_events
database.default.username = root
database.default.password =
database.default.DBDriver = MySQLi
database.default.port = 3306
```
`app/Config/App.php` automatically detects `baseURL` across `localhost:8080`, `localhost/drishya-events/public/`, or a Hostinger domain when `app.baseURL` is left commented out.

## Step 3: Create Database, Migrate & Seed
1. Start **MySQL** in XAMPP Manager.
2. Create the database:
   ```bash
   /Applications/XAMPP/xamppfiles/bin/mysql -u root -e "CREATE DATABASE IF NOT EXISTS drishya_events CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```
3. Run all 6 migrations (creates 58 normalized InnoDB tables):
   ```bash
   /Applications/XAMPP/xamppfiles/bin/php spark migrate
   ```
4. Seed roles, permissions, colleges, demo users, sample event, rounds, rubrics, labs, passes, certificates, expenses, and chatbot FAQs:
   ```bash
   /Applications/XAMPP/xamppfiles/bin/php spark db:seed DatabaseSeeder
   ```

## Step 4: Exporting MySQL Database (phpMyAdmin / mysqldump)
To export the migrated & seeded database for submission or Hostinger import:
```bash
/Applications/XAMPP/xamppfiles/bin/mysqldump -u root drishya_events > database_export.sql
```
Or open `http://localhost/phpmyadmin` -> select `drishya_events` -> **Export** -> **Quick (SQL)**.

## Step 5: Writable Directory Permissions (macOS / Linux / Hostinger)
Ensure Apache/PHP can write sessions, logs, and private uploads:
```bash
chmod -R 775 writable public/uploads
```

## Troubleshooting
- **Database connection error (`2002`)**: Verify MySQL is started in XAMPP Manager and port `3306` is active.
- **404 on routes in Apache**: Ensure `AllowOverride All` is enabled in XAMPP `httpd.conf` so `public/.htaccess` rewrites cleanly.
- **Camera QR Scanner blocked on non-localhost**: Browsers require HTTPS for `getUserMedia` camera access on remote domains; on `http://localhost` it works directly, and manual Pass ID entry works everywhere as a fallback.
