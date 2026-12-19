<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
start_app_session();

if (empty($_SESSION['admin_authenticated'])) {
    http_response_code(403);
    exit('Access denied.');
}

$submissionId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$kind = isset($_GET['kind']) && is_string($_GET['kind']) ? $_GET['kind'] : '';

if (!$submissionId || !in_array($kind, ['photo', 'tor', 'cv'], true)) {
    http_response_code(404);
    exit('Not found.');
}

try {
    $file = fetch_application_file_for_download($submissionId, $kind);
} catch (PDOException $exception) {
    error_log('Applicant download failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('Download failed.');
}

if (!$file || !is_string($file['contents'] ?? null)) {
    http_response_code(404);
    exit('Not found.');
}

$extension = strtolower((string) $file['extension']);
$mime = is_string($file['mime_type']) && $file['mime_type'] !== ''
    ? $file['mime_type']
    : 'application/octet-stream';
$downloadNames = ['photo' => '2x2-photo', 'tor' => 'transcript-of-record', 'cv' => 'cv-resume'];
$inline = isset($_GET['inline']) && $_GET['inline'] === '1';

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($file['contents']));
header('Content-Disposition: ' . ($inline || $kind === 'photo' ? 'inline' : 'attachment') . '; filename="' . $downloadNames[$kind] . '.' . $extension . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
echo $file['contents'];
exit;
