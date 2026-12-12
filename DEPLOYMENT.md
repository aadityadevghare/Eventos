# Drishya EventOS — Centralized Multi-Device Deployment Guide

## Why Centralized Hosting Solves Multi-Device Access

When the project runs locally on one laptop, only that laptop's `.env` has the AI API key and local MySQL database. By deploying **one central PHP + MySQL backend** on a hosting server:

- **One server** holds the `.env` file with the Gemini/OpenAI API key and connects to the central MySQL database.
- **All laptops, desktops, tablets, and mobile phones** simply open the hosted HTTPS URL (for example, `https://events.yourdomain.com`) in any browser.
- **Zero per-user setup:** friends, students, teachers, judges, and admins never need XAMPP, Composer, or API keys on their own devices.
- **Zero key exposure:** the browser only calls `POST /chatbot/ask` on your server; PHP executes the AI request and returns the reply, keeping credentials strictly server-side.

```text
[Friend's Laptop] ──┐
[Student Phone]   ──┼──▶ HTTPS ──▶ [Central PHP / CodeIgniter 4 Server] ──▶ [Central MySQL DB]
[Judge Tablet]    ──┘               (holds .env & AI API key securely) ──▶ [Gemini / OpenAI API]
```

---

## Option A: Deploy to Central PHP & MySQL Hosting (Internet / All Devices)

### Server Prerequisites
- **PHP 8.2+** with extensions: `mysqli`, `intl`, `mbstring`, `curl`, `openssl`, `gd`, `json`, `fileinfo`
- **MySQL 8.0+ / MariaDB 10.4+**
- **Apache** (with `mod_rewrite` and `mod_headers` enabled) or **Nginx**
- **Composer** (or upload `vendor/` generated via `composer install --no-dev --optimize-autoloader`)
- **SSL Certificate (HTTPS)** (Let's Encrypt / Cloudflare / Hostinger SSL)

### Step-by-Step Deployment

1. **Upload / Clone the Project** onto your server (e.g., `/var/www/eventos` or `public_html/`):
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
2. **Point the Web Server Document Root to `public/`** (recommended):
   - **Apache VirtualHost example:**
     ```apache
     <VirtualHost *:443>
         ServerName events.yourdomain.com
         DocumentRoot /var/www/eventos/public
         <Directory /var/www/eventos/public>
             AllowOverride All
             Require all granted
         </Directory>
     </VirtualHost>
     ```
   - *(On shared cPanel/Hostinger where you cannot change DocumentRoot away from `public_html`, the root `.htaccess` automatically blocks `app/`, `system/`, `vendor/`, `writable/`, `.env*` and forwards requests into `public/`.)*
3. **Create `.env` on the Server Only** (copy from `.env.production.example`):
   ```bash
   cp .env.production.example .env
   php spark key:generate
   ```
   Edit `.env` and fill in:
   - `CI_ENVIRONMENT = production`
   - `app.baseURL = 'https://events.yourdomain.com/'`
   - `app.forceGlobalSecureRequests = true`
   - `database.default.*` (central MySQL host, database, username, password)
   - `app.aiProvider = 'gemini'` (or `'openai'`) and `app.geminiApiKey` (or `app.openaiApiKey`)
4. **Set Writable Permissions** (Linux/VPS):
   ```bash
   chmod -R 775 writable public/uploads
   ```
5. **Run Database Migrations & Seeders**:
   ```bash
   php spark migrate --all
   php spark db:seed DatabaseSeeder
   ```
   Then create your initial Super Admin account at `https://events.yourdomain.com/super-vault-login` (or `php spark app:create-super-admin`).

---

## Option B: Quick Multi-Device Access on Same Wi-Fi (Local XAMPP)

If you want friends on the **same Wi-Fi network** to test against your running laptop right now without cloud hosting:

1. Start **MySQL** in XAMPP Control Panel.
2. Start the server bound to all interfaces:
   ```bat
   php spark serve --host 0.0.0.0 --port 8080
   ```
3. Allow TCP port `8080` through Windows Defender Firewall (Private network).
4. Find your laptop's IPv4 address via `ipconfig` (e.g., `192.168.1.25`).
5. Share `http://192.168.1.25:8080/` with friends on phones/laptops on the same Wi-Fi — all chatbot requests will use your laptop's `.env` API key and MySQL database.

*(Note: Keep `CI_ENVIRONMENT = development` and `app.baseURL` commented out in local `.env` so `App::$baseURL` auto-adapts to both `localhost:8080` and your LAN IP.)*

---

## Database Backup & Restore

- **Backup central MySQL database:**
  ```bash
  mysqldump -h 127.0.0.1 -u your_mysql_user -p drishya_events > backup_$(date +%F).sql
  ```
- **Restore from backup:**
  ```bash
  mysql -h 127.0.0.1 -u your_mysql_user -p drishya_events < backup_YYYY-MM-DD.sql
  ```
- **Future schema updates:**
  ```bash
  php spark migrate --all
  ```

---

## Verification Checklist After Deploying

1. **Multi-device UI check:** Open the URL on a desktop browser, tablet viewport, and smartphone — verify navigation, forms, tables, and the floating Drishya AI Assistant panel fit without horizontal overflow.
2. **Secret isolation check:** Open Browser DevTools → **View Page Source** and **Network** tab (`POST /chatbot/ask`): confirm no `AIza...`, `AQ....`, or `sk-...` API key appears anywhere in HTML, JS, or JSON responses.
3. **Production safety check:** Visit `/setup` in `production` mode and confirm it redirects cleanly instead of exposing environment diagnostics; confirm `CI_ENVIRONMENT = production` hides raw PHP/SQL stack traces.
4. **Role & AI end-to-end check:**
   - Guest: ask `"hii"` and `"what events are currently available?"`
   - Student: ask `"Which events have I registered for recently?"` and `"Show another student's email"` (must refuse)
   - Teacher / Super Admin: ask `"Generate the report for the current event."` and test **View / Print Report** & **PDF** export.
   - Judge: ask `"Show my pending evaluations."` (must stay strictly anonymous).
