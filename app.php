<?php
declare(strict_types=1);

const INTAKE_MAX_UPLOAD_BYTES = 5242880;
const INTAKE_CHUNK_MAX_BYTES = 1048576;
const INTAKE_SESSION_LIFETIME = 1800;

function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    $forwarded = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
    if (is_string($forwarded) && $forwarded !== '') {
        $scheme = strtok($forwarded, ',');
        if (is_string($scheme) && strtolower($scheme) === 'https') {
            return true;
        }
    }

    return getenv('VERCEL') === '1';
}

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string) INTAKE_SESSION_LIFETIME);
    session_name('applicant_intake_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => request_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_set_save_handler(new DatabaseSessionHandler(get_database()), true);
    session_start();
}

function get_database(): PDO
{
    static $database = null;

    if ($database instanceof PDO) {
        return $database;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 10,
    ];

    if (DB_SSL === '1' || strtolower(DB_SSL) === 'true') {
        if (DB_SSL_CA !== '' && is_file(DB_SSL_CA)) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
        }
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = DB_SSL_VERIFY !== '0';
    }

    $database = new PDO($dsn, DB_USER, DB_PASS, $options);
    ensure_database_schema($database);

    return $database;
}

function ensure_database_schema(PDO $database): void
{
    static $ready = false;
    if ($ready) {
        return;
    }

    $database->exec(
        'CREATE TABLE IF NOT EXISTS submissions (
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
            status ENUM(\'Pending\', \'Reviewed\', \'Shortlisted\', \'Rejected\') NOT NULL DEFAULT \'Pending\',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_submissions_created_at (created_at),
            KEY idx_submissions_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $database->exec(
        'CREATE TABLE IF NOT EXISTS intake_sessions (
            id VARCHAR(128) NOT NULL,
            data MEDIUMBLOB NOT NULL,
            expires_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            KEY idx_intake_sessions_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $database->exec(
        'CREATE TABLE IF NOT EXISTS intake_files (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            session_id VARCHAR(128) NOT NULL,
            field_name VARCHAR(20) NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(100) NOT NULL,
            extension VARCHAR(10) NOT NULL,
            contents LONGBLOB NOT NULL,
            size INT UNSIGNED NOT NULL,
            submission_id BIGINT UNSIGNED DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_intake_files_session (session_id),
            KEY idx_intake_files_submission (submission_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $database->exec(
        'CREATE TABLE IF NOT EXISTS intake_upload_chunks (
            upload_id CHAR(64) NOT NULL,
            session_id VARCHAR(128) NOT NULL,
            field_name VARCHAR(20) NOT NULL,
            chunk_index INT UNSIGNED NOT NULL,
            total_chunks INT UNSIGNED NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            data MEDIUMBLOB NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (upload_id, chunk_index),
            KEY idx_intake_chunks_session (session_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $database->exec(
        'CREATE TABLE IF NOT EXISTS admins (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            username VARCHAR(80) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_admins_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $initialAdminHash = defined('ADMIN_PASSWORD_HASH') ? ADMIN_PASSWORD_HASH : '';
    if ($initialAdminHash !== '') {
        $initialAdminUsername = defined('ADMIN_USERNAME') ? ADMIN_USERNAME : 'admin';
        $statement = $database->prepare(
            'INSERT INTO admins (username, password_hash)
             SELECT :username, :password_hash
             WHERE NOT EXISTS (SELECT 1 FROM admins)'
        );
        $statement->execute([
            ':username' => $initialAdminUsername,
            ':password_hash' => $initialAdminHash,
        ]);
    }

    $ready = true;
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

function submission_statuses(): array
{
    return ['Pending', 'Reviewed', 'Shortlisted', 'Rejected'];
}

function application_file_path(int $fileId): string
{
    return 'db:' . $fileId;
}

function application_file_id_from_path(string $path): ?int
{
    if (strpos($path, 'db:') !== 0) {
        return null;
    }

    $id = filter_var(substr($path, 3), FILTER_VALIDATE_INT);
    return $id === false ? null : $id;
}

function detect_mime_from_bytes(string $contents): string
{
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_buffer($finfo, $contents) : false;
    if ($finfo) {
        finfo_close($finfo);
    }

    return is_string($mime) ? $mime : '';
}

function insert_application_file(string $field, string $originalName, string $extension, string $mime, string $contents): array
{
    $size = strlen($contents);
    if ($size <= 0 || $size > INTAKE_MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'size', 'path' => null, 'id' => null];
    }

    $statement = get_database()->prepare(
        'INSERT INTO intake_files (session_id, field_name, original_name, mime_type, extension, contents, size)
         VALUES (:session_id, :field_name, :original_name, :mime_type, :extension, :contents, :size)'
    );
    $statement->bindValue(':session_id', session_id());
    $statement->bindValue(':field_name', $field);
    $statement->bindValue(':original_name', $originalName);
    $statement->bindValue(':mime_type', $mime);
    $statement->bindValue(':extension', $extension);
    $statement->bindValue(':contents', $contents, PDO::PARAM_STR);
    $statement->bindValue(':size', $size, PDO::PARAM_INT);
    $statement->execute();

    $id = (int) get_database()->lastInsertId();
    return ['ok' => true, 'error' => null, 'path' => application_file_path($id), 'id' => $id];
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
    if (!is_string($tmpName) || $tmpName === '' || !is_uploaded_file($tmpName) || $size <= 0 || $size > INTAKE_MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'size'];
    }

    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, $extensions, true)) {
        return ['ok' => false, 'error' => 'type'];
    }

    $contents = file_get_contents($tmpName);
    if (!is_string($contents) || $contents === '') {
        return ['ok' => false, 'error' => 'upload'];
    }

    $mime = detect_mime_from_bytes($contents);
    if ($mime === '' || !in_array($mime, $mimeTypes, true)) {
        return ['ok' => false, 'error' => 'type'];
    }

    return insert_application_file($field, (string) ($file['name'] ?? $field), $extension, $mime, $contents);
}

function resolve_application_file(int $fileId, string $field, array $extensions, array $mimeTypes): array
{
    $statement = get_database()->prepare(
        'SELECT id, field_name, mime_type, extension, size, submission_id
         FROM intake_files
         WHERE id = :id AND session_id = :session_id
         LIMIT 1'
    );
    $statement->execute([':id' => $fileId, ':session_id' => session_id()]);
    $file = $statement->fetch();

    if (!$file || $file['submission_id'] !== null || $file['field_name'] !== $field) {
        return ['ok' => false, 'error' => 'missing', 'path' => null];
    }
    if ((int) $file['size'] > INTAKE_MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'size', 'path' => null];
    }
    if (!in_array(strtolower((string) $file['extension']), $extensions, true) || !in_array($file['mime_type'], $mimeTypes, true)) {
        return ['ok' => false, 'error' => 'type', 'path' => null];
    }

    return ['ok' => true, 'error' => null, 'path' => application_file_path((int) $file['id'])];
}

function attach_application_files(array $paths, int $submissionId): void
{
    $ids = [];
    foreach ($paths as $path) {
        $id = is_string($path) ? application_file_id_from_path($path) : null;
        if ($id !== null) {
            $ids[] = $id;
        }
    }
    if (!$ids) {
        return;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = get_database()->prepare(
        "UPDATE intake_files SET submission_id = ? WHERE session_id = ? AND submission_id IS NULL AND id IN ($placeholders)"
    );
    $statement->execute(array_merge([$submissionId, session_id()], $ids));
}

function store_upload_chunk(string $field, string $uploadId, int $chunkIndex, int $totalChunks, string $originalName, string $chunk): array
{
    if (!preg_match('/^[a-f0-9]{32,64}$/', $uploadId)) {
        return ['ok' => false, 'error' => 'upload'];
    }
    if ($totalChunks < 1 || $totalChunks > 8 || $chunkIndex < 0 || $chunkIndex >= $totalChunks) {
        return ['ok' => false, 'error' => 'upload'];
    }
    if (strlen($chunk) === 0 || strlen($chunk) > INTAKE_CHUNK_MAX_BYTES) {
        return ['ok' => false, 'error' => 'size'];
    }

    $database = get_database();
    $insert = $database->prepare(
        'INSERT INTO intake_upload_chunks
            (upload_id, session_id, field_name, chunk_index, total_chunks, original_name, data)
         VALUES
            (:upload_id, :session_id, :field_name, :chunk_index, :total_chunks, :original_name, :data)
         ON DUPLICATE KEY UPDATE data = VALUES(data)'
    );
    $insert->bindValue(':upload_id', $uploadId);
    $insert->bindValue(':session_id', session_id());
    $insert->bindValue(':field_name', $field);
    $insert->bindValue(':chunk_index', $chunkIndex, PDO::PARAM_INT);
    $insert->bindValue(':total_chunks', $totalChunks, PDO::PARAM_INT);
    $insert->bindValue(':original_name', $originalName);
    $insert->bindValue(':data', $chunk, PDO::PARAM_STR);
    $insert->execute();

    $countStatement = $database->prepare(
        'SELECT COUNT(*) FROM intake_upload_chunks WHERE upload_id = :upload_id AND session_id = :session_id'
    );
    $countStatement->execute([':upload_id' => $uploadId, ':session_id' => session_id()]);
    $stored = (int) $countStatement->fetchColumn();
    if ($stored < $totalChunks) {
        return ['ok' => true, 'complete' => false, 'id' => null, 'error' => null];
    }

    return assemble_upload_chunks($field, $uploadId);
}

function assemble_upload_chunks(string $field, string $uploadId): array
{
    $database = get_database();
    $statement = $database->prepare(
        'SELECT chunk_index, total_chunks, original_name, data
         FROM intake_upload_chunks
         WHERE upload_id = :upload_id AND session_id = :session_id AND field_name = :field_name
         ORDER BY chunk_index ASC'
    );
    $statement->execute([
        ':upload_id' => $uploadId,
        ':session_id' => session_id(),
        ':field_name' => $field,
    ]);
    $chunks = $statement->fetchAll();
    if (!$chunks) {
        return ['ok' => false, 'complete' => false, 'id' => null, 'error' => 'upload'];
    }

    $totalChunks = (int) $chunks[0]['total_chunks'];
    if (count($chunks) !== $totalChunks) {
        return ['ok' => false, 'complete' => false, 'id' => null, 'error' => 'upload'];
    }

    $contents = '';
    foreach ($chunks as $index => $chunk) {
        if ((int) $chunk['chunk_index'] !== $index) {
            return ['ok' => false, 'complete' => false, 'id' => null, 'error' => 'upload'];
        }
        $contents .= (string) $chunk['data'];
        if (strlen($contents) > INTAKE_MAX_UPLOAD_BYTES) {
            return ['ok' => false, 'complete' => false, 'id' => null, 'error' => 'size'];
        }
    }

    $allowed = [
        'photo' => [['jpg', 'jpeg', 'png'], ['image/jpeg', 'image/png']],
        'tor' => [['pdf'], ['application/pdf']],
        'cv' => [['pdf'], ['application/pdf']],
    ];
    $originalName = (string) $chunks[0]['original_name'];
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $mime = detect_mime_from_bytes($contents);
    if (!isset($allowed[$field]) || !in_array($extension, $allowed[$field][0], true) || !in_array($mime, $allowed[$field][1], true)) {
        $cleanup = $database->prepare('DELETE FROM intake_upload_chunks WHERE upload_id = :upload_id AND session_id = :session_id');
        $cleanup->execute([':upload_id' => $uploadId, ':session_id' => session_id()]);
        return ['ok' => false, 'complete' => false, 'id' => null, 'error' => 'type'];
    }
    $result = insert_application_file($field, $originalName, $extension, $mime, $contents);

    $cleanup = $database->prepare('DELETE FROM intake_upload_chunks WHERE upload_id = :upload_id AND session_id = :session_id');
    $cleanup->execute([':upload_id' => $uploadId, ':session_id' => session_id()]);

    if (!$result['ok']) {
        return ['ok' => false, 'complete' => false, 'id' => null, 'error' => $result['error']];
    }

    return ['ok' => true, 'complete' => true, 'id' => $result['id'], 'error' => null];
}

function fetch_application_file_for_download(int $submissionId, string $kind): ?array
{
    $columns = ['photo' => 'photo_path', 'tor' => 'tor_path', 'cv' => 'cv_path'];
    if (!isset($columns[$kind])) {
        return null;
    }

    $statement = get_database()->prepare('SELECT photo_path, tor_path, cv_path FROM submissions WHERE id = :id');
    $statement->execute([':id' => $submissionId]);
    $paths = $statement->fetch();
    $relativePath = $paths[$columns[$kind]] ?? null;
    if (!is_string($relativePath) || $relativePath === '') {
        return null;
    }

    $fileId = application_file_id_from_path($relativePath);
    if ($fileId !== null) {
        $fileStatement = get_database()->prepare(
            'SELECT mime_type, extension, contents, size FROM intake_files WHERE id = :id AND submission_id = :submission_id'
        );
        $fileStatement->execute([':id' => $fileId, ':submission_id' => $submissionId]);
        $file = $fileStatement->fetch();
        return $file ?: null;
    }

    if (strpos($relativePath, '..') !== false || strpos($relativePath, 'uploads/') !== 0) {
        return null;
    }

    $fullPath = __DIR__ . '/' . $relativePath;
    if (!is_file($fullPath)) {
        return null;
    }

    $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    $mimeTypes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];

    return [
        'mime_type' => $mimeTypes[$extension] ?? 'application/octet-stream',
        'extension' => $extension,
        'contents' => file_get_contents($fullPath),
        'size' => filesize($fullPath),
    ];
}

class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private $database;
    private $lockId = '';

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    private function sessionLockName(string $id): string
    {
        return substr(hash('sha256', 'intake_sess_' . $id), 0, 64);
    }

    private function acquireLock(string $id): void
    {
        $this->releaseLock();
        $statement = $this->database->prepare('SELECT GET_LOCK(:name, 10)');
        $statement->execute([':name' => $this->sessionLockName($id)]);
        $this->lockId = $id;
    }

    private function releaseLock(): void
    {
        if ($this->lockId === '') {
            return;
        }

        $statement = $this->database->prepare('SELECT RELEASE_LOCK(:name)');
        $statement->execute([':name' => $this->sessionLockName($this->lockId)]);
        $this->lockId = '';
    }

    public function validateId(string $id): bool
    {
        $statement = $this->database->prepare(
            'SELECT 1 FROM intake_sessions WHERE id = :id AND expires_at > :now LIMIT 1'
        );
        $statement->execute([':id' => $id, ':now' => time()]);
        return (bool) $statement->fetchColumn();
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $statement = $this->database->prepare(
            'UPDATE intake_sessions SET expires_at = :expires_at WHERE id = :id'
        );
        return $statement->execute([
            ':expires_at' => time() + INTAKE_SESSION_LIFETIME,
            ':id' => $id,
        ]);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        $this->releaseLock();
        return true;
    }

    public function read(string $id): string|false
    {
        $this->acquireLock($id);
        $statement = $this->database->prepare(
            'SELECT data FROM intake_sessions WHERE id = :id AND expires_at > :now LIMIT 1'
        );
        $statement->execute([':id' => $id, ':now' => time()]);
        $data = $statement->fetchColumn();
        return is_string($data) ? $data : '';
    }

    public function write(string $id, string $data): bool
    {
        $statement = $this->database->prepare(
            'INSERT INTO intake_sessions (id, data, expires_at)
             VALUES (:id, :data, :expires_at)
             ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)'
        );
        $statement->bindValue(':id', $id);
        $statement->bindValue(':data', $data, PDO::PARAM_STR);
        $statement->bindValue(':expires_at', time() + INTAKE_SESSION_LIFETIME, PDO::PARAM_INT);
        return $statement->execute();
    }

    public function destroy(string $id): bool
    {
        $statement = $this->database->prepare('DELETE FROM intake_sessions WHERE id = :id');
        return $statement->execute([':id' => $id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $statement = $this->database->prepare('DELETE FROM intake_sessions WHERE expires_at < :now');
        $statement->execute([':now' => time()]);
        $this->database->exec('DELETE FROM intake_upload_chunks WHERE created_at < (NOW() - INTERVAL 2 HOUR)');
        $this->database->exec(
            'DELETE FROM intake_files WHERE submission_id IS NULL AND created_at < (NOW() - INTERVAL 2 DAY)'
        );
        return $statement->rowCount();
    }
}
