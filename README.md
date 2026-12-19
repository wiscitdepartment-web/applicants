# Applicant Intake Portal

A no-login application form for prospective employees, plus a password-protected hiring dashboard. Applicants can submit their contact details, department, position, application type, and experience; submissions are timestamped and start with `Pending` status.

## Requirements

- PHP 7.4+ with PDO MySQL enabled
- MySQL or MariaDB
- Apache/PHP (for example, XAMPP)

## XAMPP setup

1. Copy the project folder into `C:\xampp\htdocs\warlenEmp` (or your web server's document root).
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`, choose **Import**, and import `database.sql`.
4. If you cloned the repository, copy `config.example.php` to `config.php` (PowerShell: `Copy-Item config.example.php config.php`). Configure database access in `config.php`, or set `INTAKE_DB_HOST`, `INTAKE_DB_NAME`, `INTAKE_DB_USER`, and `INTAKE_DB_PASS`. Defaults are for a local XAMPP database (`127.0.0.1`, `applicant_intake`, `root`, empty password).
5. Create a strong admin password hash from a terminal:

   ```powershell
   C:\xampp\php\php.exe -r "echo password_hash('replace-with-a-strong-password', PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Copy the resulting hash into `ADMIN_PASSWORD_HASH` in your local `config.php`, or provide it through the `INTAKE_ADMIN_PASSWORD_HASH` environment variable. Do not use the example password as your real password.
6. Visit `http://localhost/warlenEmp/` to open the applicant form. Hiring staff can sign in at `http://localhost/warlenEmp/admin.php`.

## Deploying on Vercel

Vercel needs a PHP web runtime; deploying this repository as a static site makes the browser download `.php` files instead of executing them. `Dockerfile.vercel` and `Caddyfile` configure Vercel's Container preset to run the app with FrankenPHP and take priority over another detected framework. Keep the Vercel project root set to this repository's root, then push the deployment files and redeploy. If the project still uses a different framework preset, change it to **Container** in Vercel's project settings.

Before using the deployed site:

1. Create a remotely accessible MySQL/MariaDB database and import `database.sql`.
2. In Vercel project settings, add `INTAKE_DB_HOST`, `INTAKE_DB_NAME`, `INTAKE_DB_USER`, `INTAKE_DB_PASS`, and a strong `INTAKE_ADMIN_PASSWORD_HASH`. Generate the hash with the PHP command above, then redeploy. The app uses `config.example.php` as its environment-based configuration when the ignored local `config.php` is absent.
3. Do not collect real applications until uploads and PHP sessions use durable shared services. Vercel container files are temporary and not shared between instances; this app currently writes applicant documents to `uploads/` and uses file-backed PHP sessions. Use private object storage for documents and a shared session store (such as Redis) before production use.
4. Vercel function requests have a 4.5 MB body limit. This form sends all three required documents in one request (up to 5 MB each), so submissions can exceed that limit. Use client-to-private-storage uploads or host the PHP app on a service without this request-size restriction before accepting applications.

The Caddy configuration blocks direct web access to the upload directory; documents should only be served through the authenticated `download.php` handler.

## Admin dashboard

Applications appear newest first with contact details, department, position, application type, and full application details. Admins can update an application to `Pending`, `Reviewed`, `Shortlisted`, or `Rejected`. The admin session expires after 30 minutes of inactivity.

## Before production use

- The repository intentionally excludes `config.php` and uploaded applicant documents; keep these local files out of commits.
- Serve the site over HTTPS and use a strong, unique admin password.
- Use a dedicated MySQL account with access only to this database; avoid the XAMPP `root` account.
- Protect `config.php` and database backups, and configure appropriate retention and access policies for applicant personal data.
- The public application page deliberately has no applicant login. Keep the admin page and server patched, and consider adding rate limiting or a CAPTCHA if spam becomes an issue.