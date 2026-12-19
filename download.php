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
$columns = ['photo' => 'photo_path', 'tor' => 'tor_path', 'cv' => 'cv_path'];

if (!$submissionId || !isset($columns[$kind])) {
    http_response_code(404);
    exit('Not found.');
}

$statement = get_database()->prepare('SELECT photo_path, tor_path, cv_path FROM submissions WHERE id = :id');
$statement->execute([':id' => $submissionId]);
$paths = $statement->fetch();
$relativePath = $paths[$columns[$kind]] ?? null;

if (!$relativePath || strpos($relativePath, '..') !== false || strpos($relativePath, 'uploads/') !== 0) {
    http_response_code(404);
    exit('Not found.');
}

$fullPath = __DIR__ . '/' . $relativePath;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Not found.');
}

$extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
$mimeTypes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];
$mime = $mimeTypes[$extension] ?? 'application/octet-stream';
$downloadNames = ['photo' => '2x2-photo', 'tor' => 'transcript-of-record', 'cv' => 'cv-resume'];
$inline = isset($_GET['inline']) && $_GET['inline'] === '1';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($fullPath));
header('Content-Disposition: ' . ($inline || $kind === 'photo' ? 'inline' : 'attachment') . '; filename="' . $downloadNames[$kind] . '.' . $extension . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($fullPath);
exit;
