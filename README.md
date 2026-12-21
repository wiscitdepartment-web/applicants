# Applicant Intake Portal

A no-login application form for prospective employees, plus a password-protected hiring dashboard. Applicants submit contact details, qualifications, and documents. Submissions are timestamped and start with `Pending` status.

## Requirements

- PHP 8.0+ with PDO MySQL and fileinfo enabled
- MySQL or MariaDB (remote for hosted deployments; local is fine for XAMPP)
- Apache/PHP (XAMPP) or Docker/FrankenPHP (Render or Vercel)

## XAMPP setup

1. Copy the project folder into `C:\xampp\htdocs\warlenEmp` (or your web server's document root).
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`, choose **Import**, and import `database.sql`. Existing databases also gain the extra tables automatically on the next page load.
4. If you cloned the repository, copy `config.example.php` to `config.php` (PowerShell: `Copy-Item config.example.php config.php`). Configure database access in `config.php`, or set `INTAKE_DB_HOST`, `INTAKE_DB_PORT`, `INTAKE_DB_NAME`, `INTAKE_DB_USER`, and `INTAKE_DB_PASS`. Defaults are for a local XAMPP database (`127.0.0.1`, `applicant_intake`, `root`, empty password).
5. Configure the first admin credentials before opening `admin.php`. Generate a password hash from a terminal:

   ```powershell
   C:\xampp\php\php.exe -r "echo password_hash('replace-with-a-strong-password', PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Set `ADMIN_USERNAME` and `ADMIN_PASSWORD_HASH` in local `config.php`, or set `INTAKE_ADMIN_USERNAME` and `INTAKE_ADMIN_PASSWORD_HASH` in the environment. These values are used only to create the first row in the `admins` database table; after that, login checks the database record.
6. Visit `http://localhost/warlenEmp/` to open the applicant form. Hiring staff can sign in at `http://localhost/warlenEmp/admin.php`.

## Deploying on Render

1. Push the repository to GitHub and create a **Web Service** in Render using that repository.
2. Set the runtime to **Docker** and the Dockerfile path to `./Dockerfile`. The Render Dockerfile removes FrankenPHP's privileged-port capability and runs it as the unprivileged `www-data` user; it listens on Render's `PORT` (default `10000`) to avoid startup permission errors.
3. Add the `INTAKE_*` database and admin environment variables listed in the Vercel section below to the Render service settings. Use a remotely reachable MySQL/MariaDB database; Render cannot connect to your computer's XAMPP database.
4. After deployment, check `/health.php` and open `/` for the application form. Applicant documents and sessions are stored in MySQL rather than the container filesystem.

## Deploying on Vercel

This app runs on Vercel as a **Container** (FrankenPHP + Caddy). `Dockerfile`, `Dockerfile.vercel`, and `Caddyfile` are at the repository root so Vercel builds PHP instead of serving source files.

1. Create a remotely reachable MySQL/MariaDB database. Import `database.sql`, or let the app create tables on first request after the empty database exists.
2. Import the Git repository in Vercel. If the framework preset is not **Container**, set it under Project Settings → General, or run `vercel project update --framework container --yes`.
3. Do not upload or commit a `.env` file. The PHP app does not load `.env` files, and Vercel Git deployments do not use one as project settings. Use `.env.example` as a reference and add each variable under **Project Settings → Environment Variables** in Vercel, then redeploy:

   | Variable | Notes |
   | --- | --- |
   | `INTAKE_DB_HOST` | Remote MySQL host |
   | `INTAKE_DB_PORT` | `4000` for TiDB; often `3306` for other MySQL providers |
   | `INTAKE_DB_NAME` | Database name |
   | `INTAKE_DB_USER` | Dedicated app user |
   | `INTAKE_DB_PASS` | User password |
   | `INTAKE_DB_SSL` | `1` for most hosted MySQL providers |
   | `INTAKE_DB_SSL_CA` | For the included container, `/etc/ssl/certs/ca-certificates.crt` |
   | `INTAKE_DB_SSL_VERIFY` | `1` to verify the database server certificate |
   | `INTAKE_ADMIN_USERNAME` | Username for the first admin record; defaults to `admin` |
   | `INTAKE_ADMIN_PASSWORD_HASH` | Password hash used only to create the first admin record |

4. Confirm `https://your-deployment.vercel.app/health.php` returns `{"status":"ok","database":"ok"}`.
5. Open `/` to apply and `/admin.php` to review applications.

Sessions and applicant documents are stored in MySQL, so they survive container scale-in. Documents are uploaded in 1 MB chunks so submissions stay under Vercel’s 4.5 MB request body limit.

## Admin dashboard

Admin usernames and password hashes are stored in the `admins` table; the plaintext password is never stored. The initial username and hash only seed the table when it has no admin records. Applications appear newest first. Admins can update an application to `Pending`, `Reviewed`, `Shortlisted`, or `Rejected`. The admin session expires after 30 minutes of inactivity.

## Before production use

- The repository excludes `config.php` and uploaded applicant documents; keep secrets in Render or Vercel environment variables.
- Serve the site over HTTPS and use a strong, unique admin password.
- Use a dedicated MySQL account with access only to this database.
- Protect database backups and configure retention for applicant personal data.
- The public application page has no applicant login. Keep the admin page patched, and consider rate limiting or a CAPTCHA if spam becomes an issue.
