<?php
declare(strict_types=1);

define('DB_HOST', getenv('INTAKE_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('INTAKE_DB_PORT') ?: '3306');
define('DB_NAME', getenv('INTAKE_DB_NAME') ?: 'applicant_intake');
define('DB_USER', getenv('INTAKE_DB_USER') ?: 'root');
define('DB_PASS', getenv('INTAKE_DB_PASS') ?: '');
define('DB_SSL', getenv('INTAKE_DB_SSL') ?: '0');
define('DB_SSL_CA', getenv('INTAKE_DB_SSL_CA') ?: '/etc/ssl/certs/ca-certificates.crt');
define('DB_SSL_VERIFY', getenv('INTAKE_DB_SSL_VERIFY') ?: '1');

// These values create the first admin record when the database has no admins.
define('ADMIN_USERNAME', getenv('INTAKE_ADMIN_USERNAME') ?: 'admin');
define('ADMIN_PASSWORD_HASH', getenv('INTAKE_ADMIN_PASSWORD_HASH') ?: '');
