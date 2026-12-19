<?php
declare(strict_types=1);

define('DB_HOST', getenv('INTAKE_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('INTAKE_DB_NAME') ?: 'applicant_intake');
define('DB_USER', getenv('INTAKE_DB_USER') ?: 'root');
define('DB_PASS', getenv('INTAKE_DB_PASS') ?: '');

// Set this to a password_hash() value before using the admin dashboard.
define('ADMIN_PASSWORD_HASH', getenv('INTAKE_ADMIN_PASSWORD_HASH') ?: '');

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    session_name('applicant_intake_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function get_database(): PDO
{
    static $database = null;

    if ($database instanceof PDO) {
        return $database;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $database = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $database;
}

function escape_html($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_is_valid(): bool
{
    return isset($_SESSION['csrf_token'], $_POST['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

function applicant_education_levels(): array
{
    return [
        'High School',
        'Senior High School',
        'Vocational / Technical Course',
        'College Diploma',
        "Bachelor's Degree",
        "Master's Degree",
        'Doctorate',
        'Other',
    ];
}

function store_application_upload(string $field, array $extensions, array $mimeTypes): array
{
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field])) {
        return ['ok' => false, 'error' => 'missing'];
    }

    $file = $_FILES[$field];
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'missing'];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'upload'];
    }

    $tmpName = $file['tmp_name'] ?? '';
    $size = (int) ($file['size'] ?? 0);
    if (!is_string($tmpName) || $tmpName === '' || !is_uploaded_file($tmpName) || $size <= 0 || $size > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'size'];
    }

    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, $extensions, true)) {
        return ['ok' => false, 'error' => 'type'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $tmpName) : false;
    if ($finfo) {
        finfo_close($finfo);
    }
    if (!is_string($mime) || !in_array($mime, $mimeTypes, true)) {
        return ['ok' => false, 'error' => 'type'];
    }

    $directory = __DIR__ . '/uploads';
    if (!is_dir($directory) && !mkdir($directory, 0750, true)) {
        return ['ok' => false, 'error' => 'server'];
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($tmpName, $directory . '/' . $filename)) {
        return ['ok' => false, 'error' => 'server'];
    }

    return ['ok' => true, 'path' => 'uploads/' . $filename, 'error' => null];
}

function submission_statuses(): array
{
    return ['Pending', 'Reviewed', 'Shortlisted', 'Rejected'];
}