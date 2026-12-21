# TiDB Cloud Setup for Vercel Deployment

## 1. Get the Correct CA Certificate from TiDB Cloud

The `isrgrootx1.pem` you have is a general root CA. TiDB Cloud requires its specific CA certificate:

1. Go to [TiDB Cloud Console](https://tidbcloud.com)
2. Select your cluster
3. Click **Connect** → **General**
4. Under **TLS/SSL**, click **Download CA Certificate**
5. Save it as `tidb-ca.pem` in this project folder

## 2. Update Environment Variables in Vercel

In your Vercel project settings, add these environment variables:

```
INTAKE_DB_HOST=<your TiDB host>
INTAKE_DB_PORT=4000
INTAKE_DB_NAME=applicant_intake
INTAKE_DB_USER=<your TiDB username>
INTAKE_DB_PASS=<your TiDB password>
INTAKE_DB_SSL=1
INTAKE_DB_SSL_CA=/etc/ssl/certs/ca-certificates.crt
INTAKE_DB_SSL_VERIFY=1
INTAKE_ADMIN_USERNAME=admin
INTAKE_ADMIN_PASSWORD_HASH=<your admin password hash>
```

Keep database usernames and passwords in the hosting provider's environment-variable settings, not in this file or source control. The container includes the system CA bundle at the path above; if your TiDB cluster requires its downloaded CA certificate, include that certificate in the image and set `INTAKE_DB_SSL_CA` to its absolute path.

The admin username and hash seed the first row in the `admins` table only when it is empty; subsequent sign-ins are verified against the database record.

## 3. Create the Database in TiDB Cloud

Since your TiDB Cloud database is named `sys`, you need to create the `applicant_intake` database:

```sql
CREATE DATABASE IF NOT EXISTS applicant_intake
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE applicant_intake;

CREATE TABLE IF NOT EXISTS submissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    applicant_name VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(40) DEFAULT NULL,
    department VARCHAR(80) DEFAULT NULL,
    position VARCHAR(160) NOT NULL,
    application_type VARCHAR(30) DEFAULT NULL,
    details MEDIUMTEXT DEFAULT NULL,
    current_address VARCHAR(255) NOT NULL,
    date_of_birth DATE NOT NULL,
    age SMALLINT UNSIGNED NOT NULL,
    software_proficiency TEXT NOT NULL,
    educational_attainment VARCHAR(60) NOT NULL,
    year_graduated VARCHAR(20) NOT NULL,
    years_of_experience DECIMAL(4,1) NOT NULL,
    willing_deploy VARCHAR(3) NOT NULL,
    licenses_certificates TEXT NOT NULL,
    prc_tesda_number VARCHAR(60) DEFAULT NULL,
    photo_path VARCHAR(255) DEFAULT NULL,
    tor_path VARCHAR(255) DEFAULT NULL,
    cv_path VARCHAR(255) DEFAULT NULL,
    status ENUM('Pending', 'Reviewed', 'Shortlisted', 'Rejected') NOT NULL DEFAULT 'Pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_submissions_created_at (created_at),
    KEY idx_submissions_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

You can run this SQL in the TiDB Cloud SQL Editor.

## 4. For Local Testing (XAMPP)

To test locally with TiDB Cloud, update `config.php`:

```php
define('DB_HOST', '<your TiDB host>');
define('DB_PORT', '4000');
define('DB_NAME', 'applicant_intake');
define('DB_USER', '<your TiDB username>');
define('DB_PASS', '<your TiDB password>');
define('DB_SSL', '1');
define('DB_SSL_CA', __DIR__ . '/tidb-ca.pem');
define('DB_SSL_VERIFY', '1');
```

## 5. Important: File Uploads

Vercel's file system is ephemeral — the `uploads/` folder won't persist. For production, you need:

### Option A: Use Cloud Storage (Recommended)
- AWS S3, Cloudflare R2, or Vercel Blob Storage
- Store file URLs in the database instead of local paths

### Option B: Use a Managed Upload Service
- Uploadcare, Cloudinary, or Filestack
- They handle storage and CDN

The current `uploads/` folder works for local testing only.

## SSL Troubleshooting

If you still get SSL errors with the correct CA certificate:

1. Ensure your MySQL client supports TLS 1.2+
2. Try with `DB_SSL_VERIFY=0` (not recommended for production)
3. Check if TiDB Cloud requires a client certificate (advanced setup)
